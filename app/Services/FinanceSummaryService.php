<?php

namespace App\Services;

use App\Models\Client;
use App\Models\Commission;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * The one place the finance dashboard's money figures are computed, joining
 * the three money sources: invoices (what was billed), payments (what came
 * in) and operasional expenses plus sales commissions (what went out).
 *
 * - Omset: invoices whose billing period falls in the range.
 * - Penerimaan: payments whose payment date falls in the range.
 * - Biaya: operasional expenses spent in the range, plus commissions earned
 *   in it (owed to sales from the moment they're earned, paid out or not).
 * - Laba bersih: penerimaan minus biaya.
 */
class FinanceSummaryService
{
    public const PAYMENT_METHODS = [
        'cash' => 'Tunai',
        'transfer' => 'Transfer',
        'midtrans' => 'Online (Midtrans)',
    ];

    /** Unpaid balance of an invoice: its amount minus what's already been paid on it. */
    private const BALANCE_SQL = 'invoices.amount - coalesce((select sum(payments.amount) from payments where payments.invoice_id = invoices.id), 0)';

    public function __construct(private readonly CashDepositService $deposits) {}

    /**
     * Headline figures of one period.
     *
     * @return array{billed: float, billed_count: int, collected: float, collection_rate: float|null, received: float, received_count: int, operational: float, commission: float, cost: float, net: float, margin: float|null}
     */
    public function totals(Carbon $from, Carbon $to): array
    {
        $billedInvoices = $this->invoicesBilledIn($from, $to);

        $billed = (float) (clone $billedInvoices)->sum('amount');
        $collected = (float) Payment::query()
            ->whereIn('invoice_id', (clone $billedInvoices)->select('id'))
            ->sum('amount');

        $receivedQuery = Payment::query()->whereBetween('paid_at', [$from, $to]);
        $received = (float) (clone $receivedQuery)->sum('amount');

        $operational = (float) Expense::query()->whereBetween('spent_at', [$from->toDateString(), $to->toDateString()])->sum('amount');
        $commission = (float) Commission::query()->whereBetween('created_at', [$from, $to])->sum('amount');
        $cost = $operational + $commission;
        $net = $received - $cost;

        return [
            'billed' => $billed,
            'billed_count' => (clone $billedInvoices)->count(),
            'collected' => $collected,
            'collection_rate' => $billed > 0 ? round($collected / $billed * 100, 1) : null,
            'received' => $received,
            'received_count' => (clone $receivedQuery)->count(),
            'operational' => $operational,
            'commission' => $commission,
            'cost' => $cost,
            'net' => $net,
            'margin' => $received > 0 ? round($net / $received * 100, 1) : null,
        ];
    }

    /**
     * Month by month figures of one year, for the trend charts and table.
     *
     * @return list<array{month: int, label: string, billed: float, collected: float, received: float, operational: float, commission: float, cost: float, net: float}>
     */
    public function monthly(int $year): array
    {
        $billed = Invoice::query()
            ->where('period_year', $year)
            ->groupBy('period_month')
            ->selectRaw('period_month, sum(amount) as total')
            ->pluck('total', 'period_month');

        $collected = Payment::query()
            ->join('invoices', 'invoices.id', '=', 'payments.invoice_id')
            ->where('invoices.period_year', $year)
            ->groupBy('invoices.period_month')
            ->selectRaw('invoices.period_month, sum(payments.amount) as total')
            ->pluck('total', 'period_month');

        $start = Carbon::create($year, 1, 1)->startOfDay();
        $end = $start->copy()->endOfYear();

        $received = $this->sumPerMonth(Payment::query()->whereBetween('paid_at', [$start, $end])->get(['paid_at', 'amount']), 'paid_at');
        $operational = $this->sumPerMonth(Expense::query()->whereBetween('spent_at', [$start->toDateString(), $end->toDateString()])->get(['spent_at', 'amount']), 'spent_at');
        $commission = $this->sumPerMonth(Commission::query()->whereBetween('created_at', [$start, $end])->get(['created_at', 'amount']), 'created_at');

        return collect(range(1, 12))
            ->map(function (int $month) use ($year, $billed, $collected, $received, $operational, $commission): array {
                $cost = ($operational[$month] ?? 0.0) + ($commission[$month] ?? 0.0);

                return [
                    'month' => $month,
                    'label' => Carbon::create($year, $month, 1)->translatedFormat('M'),
                    'billed' => (float) ($billed[$month] ?? 0),
                    'collected' => (float) ($collected[$month] ?? 0),
                    'received' => $received[$month] ?? 0.0,
                    'operational' => $operational[$month] ?? 0.0,
                    'commission' => $commission[$month] ?? 0.0,
                    'cost' => $cost,
                    'net' => ($received[$month] ?? 0.0) - $cost,
                ];
            })
            ->all();
    }

    /**
     * Money received in the period, per payment method.
     *
     * @return list<array{key: string, label: string, value: float, count: int}>
     */
    public function incomeByMethod(Carbon $from, Carbon $to): array
    {
        $rows = Payment::query()
            ->whereBetween('paid_at', [$from, $to])
            ->groupBy('method')
            ->selectRaw('method, sum(amount) as total, count(*) as aggregate_count')
            ->get()
            ->keyBy('method');

        return collect(self::PAYMENT_METHODS)
            ->map(fn (string $label, string $method): array => [
                'key' => $method,
                'label' => $label,
                'value' => (float) ($rows[$method]->total ?? 0),
                'count' => (int) ($rows[$method]->aggregate_count ?? 0),
            ])
            ->values()
            ->all();
    }

    /**
     * Where the money went in the period: each operasional category, plus the
     * sales commissions earned. Empty lines are left out, biggest first.
     *
     * @return list<array{key: string, label: string, value: float}>
     */
    public function costBreakdown(Carbon $from, Carbon $to): array
    {
        $expenses = Expense::query()
            ->whereBetween('spent_at', [$from->toDateString(), $to->toDateString()])
            ->groupBy('category')
            ->selectRaw('category, sum(amount) as total')
            ->pluck('total', 'category');

        $commissions = Commission::query()
            ->whereBetween('created_at', [$from, $to])
            ->groupBy('type')
            ->selectRaw('type, sum(amount) as total')
            ->pluck('total', 'type');

        return collect(ExpenseCategory::labels())
            ->map(fn (string $label, string $category): array => [
                'key' => $category,
                'label' => $label,
                'value' => (float) ($expenses[$category] ?? 0),
            ])
            ->push(['key' => 'commission_monthly', 'label' => 'Komisi Sales (Bulanan)', 'value' => (float) ($commissions['monthly'] ?? 0)])
            ->push(['key' => 'commission_first_join', 'label' => 'Komisi Sales (First Join)', 'value' => (float) ($commissions['first_join'] ?? 0)])
            ->filter(fn (array $row): bool => $row['value'] > 0)
            ->sortByDesc('value')
            ->values()
            ->all();
    }

    /**
     * Where the business stands today, whatever period is selected: money
     * still owed by customers, cash collectors haven't handed in, commission
     * owed to sales, and the recurring revenue of the active customer base.
     *
     * @return array{receivable: float, receivable_count: int, overdue: float, overdue_count: int, held_cash: float, held_count: int, commission_payable: float, commission_payable_count: int, active_clients: int, mrr: float, arpu: float}
     */
    public function position(): array
    {
        $today = Carbon::today()->toDateString();
        $unpaid = $this->unpaidInvoices();

        $receivable = (clone $unpaid)->selectRaw('count(*) as aggregate_count, coalesce(sum('.self::BALANCE_SQL.'), 0) as total')->first();
        $overdue = (clone $unpaid)->where('invoices.due_date', '<', $today)
            ->selectRaw('count(*) as aggregate_count, coalesce(sum('.self::BALANCE_SQL.'), 0) as total')
            ->first();

        $held = Payment::query()->undepositedCash();
        $payable = Commission::query()->where('status', 'pending');

        $active = Client::query()->where('clients.status', 'active');
        $activeClients = (clone $active)->count();
        $mrr = (float) (clone $active)->join('packages', 'packages.id', '=', 'clients.package_id')->sum('packages.price');

        return [
            'receivable' => (float) $receivable->total,
            'receivable_count' => (int) $receivable->aggregate_count,
            'overdue' => (float) $overdue->total,
            'overdue_count' => (int) $overdue->aggregate_count,
            'held_cash' => (float) (clone $held)->sum('amount'),
            'held_count' => (clone $held)->count(),
            'commission_payable' => (float) (clone $payable)->sum('amount'),
            'commission_payable_count' => (clone $payable)->count(),
            'active_clients' => $activeClients,
            'mrr' => $mrr,
            'arpu' => $activeClients > 0 ? round($mrr / $activeClients) : 0.0,
        ];
    }

    /**
     * Setoran of the collectors: what reached the office in the period, and
     * what is still stuck with them today, either not handed in yet or in a
     * setoran waiting for verification. One row per collector, the ones
     * holding the most money first.
     *
     * @return array{deposited: float, deposited_count: int, available: float, available_count: int, pending: float, pending_count: int, collectors: list<array{collector_id: int, name: string, available: float, available_count: int, pending: float, pending_count: int, oldest_paid_at: string|null, deposited: float, deposited_count: int}>}
     */
    public function collectorDeposits(Carbon $from, Carbon $to): array
    {
        $balances = $this->deposits->balancesByCollector();

        $deposited = Payment::query()
            ->whereIn('payments.method', Payment::HELD_METHODS)
            ->whereNotNull('payments.collector_id')
            ->where('payments.is_history', false)
            ->whereBetween('payments.deposited_at', [$from, $to])
            ->groupBy('payments.collector_id')
            ->selectRaw('payments.collector_id, sum(payments.amount) as total, count(*) as aggregate_count')
            ->toBase()
            ->get()
            ->keyBy('collector_id');

        $collectorIds = collect(array_keys($balances))
            ->merge($deposited->keys())
            ->map(fn (int|string $id): int => (int) $id)
            ->unique()
            ->values();

        $names = User::query()->whereKey($collectorIds)->pluck('name', 'id');

        $collectors = $collectorIds
            ->map(fn (int $id): array => [
                'collector_id' => $id,
                'name' => $names[$id] ?? '-',
                'available' => $balances[$id]['available'] ?? 0.0,
                'available_count' => $balances[$id]['available_count'] ?? 0,
                'pending' => $balances[$id]['pending'] ?? 0.0,
                'pending_count' => $balances[$id]['pending_count'] ?? 0,
                'oldest_paid_at' => ($balances[$id]['oldest_paid_at'] ?? null)?->toIso8601String(),
                'deposited' => (float) ($deposited[$id]->total ?? 0),
                'deposited_count' => (int) ($deposited[$id]->aggregate_count ?? 0),
            ])
            ->sort(fn (array $a, array $b): int => [$b['available'] + $b['pending'], $b['deposited']] <=> [$a['available'] + $a['pending'], $a['deposited']])
            ->values();

        return [
            'deposited' => (float) $collectors->sum('deposited'),
            'deposited_count' => (int) $collectors->sum('deposited_count'),
            'available' => (float) $collectors->sum('available'),
            'available_count' => (int) $collectors->sum('available_count'),
            'pending' => (float) $collectors->sum('pending'),
            'pending_count' => (int) $collectors->sum('pending_count'),
            'collectors' => $collectors->all(),
        ];
    }

    /**
     * Unpaid balances by how far past their due date they are.
     *
     * @return list<array{key: string, label: string, value: float, count: int}>
     */
    public function receivableAging(): array
    {
        $today = Carbon::today();

        $buckets = [
            'current' => ['label' => 'Belum jatuh tempo', 'value' => 0.0, 'count' => 0],
            'days_30' => ['label' => 'Telat 1–30 hari', 'value' => 0.0, 'count' => 0],
            'days_60' => ['label' => 'Telat 31–60 hari', 'value' => 0.0, 'count' => 0],
            'days_more' => ['label' => 'Telat > 60 hari', 'value' => 0.0, 'count' => 0],
        ];

        $this->unpaidInvoices()
            ->selectRaw('invoices.due_date, ('.self::BALANCE_SQL.') as balance')
            ->toBase()
            ->get()
            ->each(function (object $row) use (&$buckets, $today): void {
                $daysLate = (int) Carbon::parse($row->due_date)->startOfDay()->diffInDays($today, false);

                $key = match (true) {
                    $daysLate <= 0 => 'current',
                    $daysLate <= 30 => 'days_30',
                    $daysLate <= 60 => 'days_60',
                    default => 'days_more',
                };

                $buckets[$key]['value'] += (float) $row->balance;
                $buckets[$key]['count']++;
            });

        return collect($buckets)
            ->map(fn (array $bucket, string $key): array => ['key' => $key, ...$bucket])
            ->values()
            ->all();
    }

    /**
     * Customers owing the most on bills already past due.
     *
     * @return list<array{client_id: int, name: string, village: string|null, months: int, amount: float, oldest_due: string}>
     */
    public function topArrears(int $limit = 8): array
    {
        return $this->unpaidInvoices()
            ->join('clients', 'clients.id', '=', 'invoices.client_id')
            ->where('invoices.due_date', '<', Carbon::today()->toDateString())
            ->groupBy('clients.id', 'clients.name', 'clients.village')
            ->selectRaw('clients.id as client_id, clients.name, clients.village, count(*) as months, sum('.self::BALANCE_SQL.') as amount, min(invoices.due_date) as oldest_due')
            ->orderByDesc('amount')
            ->limit($limit)
            ->toBase()
            ->get()
            ->map(fn (object $row): array => [
                'client_id' => (int) $row->client_id,
                'name' => $row->name,
                'village' => $row->village,
                'months' => (int) $row->months,
                'amount' => (float) $row->amount,
                'oldest_due' => Carbon::parse($row->oldest_due)->toDateString(),
            ])
            ->all();
    }

    /**
     * The latest money movements of the period, in and out, as one ledger.
     *
     * @return list<array{key: string, direction: 'in'|'out', date: string, title: string, detail: string, amount: float}>
     */
    public function recentTransactions(Carbon $from, Carbon $to, int $limit = 10): array
    {
        $payments = Payment::query()
            ->whereBetween('paid_at', [$from, $to])
            ->with(['invoice:id,client_id,period_month,period_year', 'invoice.client:id,name', 'collector:id,name'])
            ->latest('paid_at')
            ->latest('id')
            ->limit($limit)
            ->get()
            ->map(fn (Payment $payment): array => [
                'key' => 'payment-'.$payment->id,
                'direction' => 'in',
                'date' => $payment->paid_at->toIso8601String(),
                'title' => $payment->invoice?->client?->name ?? 'Pembayaran',
                'detail' => collect([
                    self::PAYMENT_METHODS[$payment->method] ?? $payment->method,
                    $payment->invoice ? 'Tagihan '.Carbon::create($payment->invoice->period_year, $payment->invoice->period_month, 1)->translatedFormat('F Y') : null,
                    $payment->collector?->name,
                    $payment->is_history ? 'Data lama' : null,
                ])->filter()->implode(' · '),
                'amount' => (float) $payment->amount,
            ]);

        $labels = ExpenseCategory::labels();

        $expenses = Expense::query()
            ->whereBetween('spent_at', [$from->toDateString(), $to->toDateString()])
            ->latest('spent_at')
            ->latest('id')
            ->limit($limit)
            ->get()
            ->map(fn (Expense $expense): array => [
                'key' => 'expense-'.$expense->id,
                'direction' => 'out',
                'date' => $expense->spent_at->toIso8601String(),
                'title' => $labels[$expense->category] ?? $expense->category,
                'detail' => (string) ($expense->description ?? 'Operasional'),
                'amount' => (float) $expense->amount,
            ]);

        return $payments->concat($expenses)
            ->sortByDesc('date')
            ->take($limit)
            ->values()
            ->all();
    }

    /**
     * @return Builder<Invoice>
     */
    private function invoicesBilledIn(Carbon $from, Carbon $to): Builder
    {
        $fromKey = $from->year * 100 + $from->month;
        $toKey = $to->year * 100 + $to->month;

        return Invoice::query()->whereRaw('(period_year * 100 + period_month) between ? and ?', [$fromKey, $toKey]);
    }

    /**
     * @return Builder<Invoice>
     */
    private function unpaidInvoices(): Builder
    {
        return Invoice::query()->where('invoices.status', '!=', 'paid');
    }

    /**
     * @param  Collection<int, Model>  $rows
     * @return array<int, float>
     */
    private function sumPerMonth(Collection $rows, string $dateColumn): array
    {
        return $rows
            ->groupBy(fn ($row): int => Carbon::parse($row->{$dateColumn})->month)
            ->map(fn (Collection $group): float => (float) $group->sum('amount'))
            ->all();
    }
}
