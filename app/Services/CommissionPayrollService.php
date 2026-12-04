<?php

namespace App\Services;

use App\Models\Client;
use App\Models\Commission;
use App\Models\CommissionPayout;
use App\Models\Invoice;
use App\Models\Sales;
use App\Models\User;
use App\Notifications\CommissionPayoutPaid;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Monthly commission payroll: what each sales is owed for a period and
 * whether it has been transferred.
 *
 * The payroll for a month settles every still-pending commission earned up
 * to the end of that month, so anything left over from earlier months is
 * carried into it instead of being forgotten.
 */
class CommissionPayrollService
{
    /**
     * @return Collection<int, array{
     *     sales_id: int,
     *     name: string,
     *     status: 'active'|'inactive',
     *     bank_name: string|null,
     *     bank_account_number: string|null,
     *     bank_account_name: string|null,
     *     has_bank_account: bool,
     *     earned_in_period: float,
     *     outstanding: float,
     *     outstanding_count: int,
     *     arrears: float,
     *     history_outstanding: float,
     *     paid_in_period: float,
     *     last_paid_at: string|null,
     *     payroll_status: 'paid'|'partial'|'unpaid',
     * }>
     */
    public function summary(int $year, int $month): Collection
    {
        [$start, $end] = $this->periodBounds($year, $month);

        $outstanding = Commission::query()
            ->where('status', 'pending')
            ->where('created_at', '<=', $end)
            ->selectRaw('sales_id, sum(amount) as total, count(*) as total_count')
            ->selectRaw('sum(case when created_at < ? then amount else 0 end) as arrears', [$start])
            ->selectRaw('sum(case when is_history = 1 then amount else 0 end) as history')
            ->groupBy('sales_id')
            ->get()
            ->keyBy('sales_id');

        $earned = Commission::query()
            ->whereBetween('created_at', [$start, $end])
            ->selectRaw('sales_id, sum(amount) as total')
            ->groupBy('sales_id')
            ->pluck('total', 'sales_id');

        $payouts = CommissionPayout::query()
            ->where('period_year', $year)
            ->where('period_month', $month)
            ->selectRaw('sales_id, sum(amount) as total, max(paid_at) as last_paid_at')
            ->groupBy('sales_id')
            ->get()
            ->keyBy('sales_id');

        $salesIds = $outstanding->keys()->merge($earned->keys())->merge($payouts->keys())->unique();

        return Sales::query()
            ->whereIn('id', $salesIds)
            ->orderBy('name')
            ->get()
            ->map(function (Sales $sales) use ($outstanding, $earned, $payouts): array {
                $owed = (float) ($outstanding[$sales->id]->total ?? 0);
                $paid = (float) ($payouts[$sales->id]->total ?? 0);

                return [
                    'sales_id' => $sales->id,
                    'name' => $sales->name,
                    'status' => $sales->status,
                    'bank_name' => $sales->bank_name,
                    'bank_account_number' => $sales->bank_account_number,
                    'bank_account_name' => $sales->bank_account_name,
                    'has_bank_account' => $sales->hasBankAccount(),
                    'earned_in_period' => (float) ($earned[$sales->id] ?? 0),
                    'outstanding' => $owed,
                    'outstanding_count' => (int) ($outstanding[$sales->id]->total_count ?? 0),
                    'arrears' => (float) ($outstanding[$sales->id]->arrears ?? 0),
                    'history_outstanding' => (float) ($outstanding[$sales->id]->history ?? 0),
                    'paid_in_period' => $paid,
                    'last_paid_at' => isset($payouts[$sales->id]) ? Carbon::parse($payouts[$sales->id]->last_paid_at)->toIso8601String() : null,
                    'payroll_status' => match (true) {
                        $owed > 0 && $paid > 0 => 'partial',
                        $owed > 0 => 'unpaid',
                        default => 'paid',
                    },
                ];
            })
            ->values();
    }

    /**
     * Settle every pending commission a sales earned up to the end of the
     * period as one payout, snapshotting the bank account it went to.
     * Returns null when there was nothing left to pay.
     */
    public function pay(Sales $sales, int $year, int $month, User $paidBy, ?string $reference = null): ?CommissionPayout
    {
        [, $end] = $this->periodBounds($year, $month);

        $payout = DB::transaction(function () use ($sales, $year, $month, $paidBy, $reference, $end): ?CommissionPayout {
            $commissions = Commission::query()
                ->where('sales_id', $sales->id)
                ->where('status', 'pending')
                ->where('created_at', '<=', $end)
                ->lockForUpdate()
                ->get();

            if ($commissions->isEmpty()) {
                return null;
            }

            $now = Carbon::now();

            $payout = CommissionPayout::create([
                'sales_id' => $sales->id,
                'period_year' => $year,
                'period_month' => $month,
                'amount' => $commissions->sum('amount'),
                'commissions_count' => $commissions->count(),
                'method' => CommissionPayout::METHOD_TRANSFER,
                'bank_name' => $sales->bank_name,
                'bank_account_number' => $sales->bank_account_number,
                'bank_account_name' => $sales->bank_account_name,
                'reference' => $reference,
                'paid_by' => $paidBy->id,
                'paid_at' => $now,
            ]);

            Commission::query()
                ->whereKey($commissions->modelKeys())
                ->update([
                    'status' => 'paid',
                    'paid_at' => $now,
                    'commission_payout_id' => $payout->id,
                ]);

            return $payout;
        });

        if ($payout) {
            $sales->user?->notify(new CommissionPayoutPaid($payout));
        }

        return $payout;
    }

    /**
     * Commissions credited from backfilled ("Input Riwayat") payments — the
     * data carried over from the company spreadsheet — earned up to the end
     * of the period, per sales and per client. Clients whose imported bills
     * or commissions add up to Rp0 are left out.
     *
     * @return Collection<int, array{
     *     sales_id: int,
     *     name: string,
     *     clients_count: int,
     *     invoices_count: int,
     *     first_period: string|null,
     *     last_period: string|null,
     *     total: float,
     *     pending: float,
     *     settled_external: float,
     *     settled_transfer: float,
     *     status: 'paid'|'partial'|'unpaid',
     *     clients: list<array{
     *         client_id: int,
     *         name: string,
     *         invoices_count: int,
     *         invoice_total: float,
     *         first_period: string|null,
     *         last_period: string|null,
     *         total: float,
     *         pending: float,
     *         settled_external: float,
     *         settled_transfer: float,
     *         status: 'paid'|'partial'|'unpaid',
     *     }>,
     * }>
     */
    public function historySummary(int $year, int $month): Collection
    {
        [, $end] = $this->periodBounds($year, $month);

        $perClient = Commission::query()
            ->leftJoin('commission_payouts', 'commission_payouts.id', '=', 'commissions.commission_payout_id')
            ->where('commissions.is_history', true)
            ->where('commissions.created_at', '<=', $end)
            ->groupBy('commissions.sales_id', 'commissions.client_id')
            ->selectRaw('commissions.sales_id, commissions.client_id, sum(commissions.amount) as total')
            ->selectRaw("sum(case when commissions.status = 'pending' then commissions.amount else 0 end) as pending")
            ->selectRaw("sum(case when commissions.status = 'paid' and commission_payouts.method = 'external' then commissions.amount else 0 end) as settled_external")
            ->toBase()
            ->get();

        $clientIds = $perClient->pluck('client_id')->unique()->values();

        $invoices = Invoice::query()
            ->whereIn('client_id', $clientIds)
            ->where('amount', '>', 0)
            ->where('paid_at', '<=', $end)
            ->whereHas('payments', fn ($query) => $query->where('is_history', true))
            ->groupBy('client_id')
            ->selectRaw('client_id, count(*) as invoices_count, sum(amount) as invoice_total')
            ->selectRaw('min(period_year * 100 + period_month) as first_period, max(period_year * 100 + period_month) as last_period')
            ->toBase()
            ->get()
            ->keyBy('client_id');

        $clientNames = Client::query()->whereIn('id', $clientIds)->pluck('name', 'id');

        return Sales::query()
            ->whereIn('id', $perClient->pluck('sales_id')->unique())
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(function (Sales $sales) use ($perClient, $invoices, $clientNames): ?array {
                $clients = $perClient
                    ->where('sales_id', $sales->id)
                    ->map(function (object $row) use ($invoices, $clientNames): array {
                        $invoice = $invoices[$row->client_id] ?? null;
                        $total = (float) $row->total;
                        $pending = (float) $row->pending;
                        $external = (float) $row->settled_external;

                        return [
                            'client_id' => (int) $row->client_id,
                            'name' => (string) ($clientNames[$row->client_id] ?? '-'),
                            'invoices_count' => (int) ($invoice->invoices_count ?? 0),
                            'invoice_total' => (float) ($invoice->invoice_total ?? 0),
                            'first_period' => $this->periodKey($invoice->first_period ?? null),
                            'last_period' => $this->periodKey($invoice->last_period ?? null),
                            'total' => $total,
                            'pending' => $pending,
                            'settled_external' => $external,
                            'settled_transfer' => max(0.0, $total - $pending - $external),
                            'status' => $this->settlementStatus($total, $pending),
                        ];
                    })
                    ->filter(fn (array $client): bool => $client['total'] > 0 && $client['invoice_total'] > 0)
                    ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)
                    ->values();

                if ($clients->isEmpty()) {
                    return null;
                }

                $total = (float) $clients->sum('total');
                $pending = (float) $clients->sum('pending');

                return [
                    'sales_id' => $sales->id,
                    'name' => $sales->name,
                    'clients_count' => $clients->count(),
                    'invoices_count' => (int) $clients->sum('invoices_count'),
                    'first_period' => $clients->pluck('first_period')->filter()->min(),
                    'last_period' => $clients->pluck('last_period')->filter()->max(),
                    'total' => $total,
                    'pending' => $pending,
                    'settled_external' => (float) $clients->sum('settled_external'),
                    'settled_transfer' => (float) $clients->sum('settled_transfer'),
                    'status' => $this->settlementStatus($total, $pending),
                    'clients' => $clients->all(),
                ];
            })
            ->filter()
            ->values();
    }

    /**
     * Record a sales' still-unpaid imported-history commissions (up to the
     * end of the period) as already paid outside the app: one "external"
     * payout, no bank transfer and no notification to the sales. Returns
     * null when there was nothing left to settle.
     */
    public function settleHistoryExternally(Sales $sales, int $year, int $month, User $settledBy, ?string $note = null): ?CommissionPayout
    {
        [, $end] = $this->periodBounds($year, $month);

        return DB::transaction(function () use ($sales, $year, $month, $settledBy, $note, $end): ?CommissionPayout {
            $commissions = Commission::query()
                ->where('sales_id', $sales->id)
                ->where('is_history', true)
                ->where('status', 'pending')
                ->where('created_at', '<=', $end)
                ->lockForUpdate()
                ->get();

            if ($commissions->isEmpty()) {
                return null;
            }

            $now = Carbon::now();

            $payout = CommissionPayout::create([
                'sales_id' => $sales->id,
                'period_year' => $year,
                'period_month' => $month,
                'amount' => $commissions->sum('amount'),
                'commissions_count' => $commissions->count(),
                'method' => CommissionPayout::METHOD_EXTERNAL,
                'reference' => $note,
                'paid_by' => $settledBy->id,
                'paid_at' => $now,
            ]);

            Commission::query()
                ->whereKey($commissions->modelKeys())
                ->update([
                    'status' => 'paid',
                    'paid_at' => $now,
                    'commission_payout_id' => $payout->id,
                ]);

            return $payout;
        });
    }

    /**
     * @return 'paid'|'partial'|'unpaid'
     */
    private function settlementStatus(float $total, float $pending): string
    {
        return match (true) {
            $pending <= 0 => 'paid',
            $pending < $total => 'partial',
            default => 'unpaid',
        };
    }

    /**
     * "YYYY-MM" from a `year * 100 + month` number.
     */
    private function periodKey(int|string|null $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = (int) $value;

        return sprintf('%04d-%02d', intdiv($value, 100), $value % 100);
    }

    /**
     * Indonesian label of a payroll period, e.g. "November 2026".
     */
    public function periodLabel(int $year, int $month): string
    {
        return Carbon::create($year, $month, 1)->locale('id')->translatedFormat('F Y');
    }

    /**
     * @return array{0: Carbon, 1: Carbon}
     */
    private function periodBounds(int $year, int $month): array
    {
        $start = Carbon::create($year, $month, 1)->startOfMonth();

        return [$start, $start->copy()->endOfMonth()];
    }
}
