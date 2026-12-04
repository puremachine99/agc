<?php

namespace App\Services;

use App\Models\Commission;
use App\Models\Invoice;
use App\Models\Sales;
use App\Models\SalesCommissionRule;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;

/**
 * Aggregate commission figures shared by the per-sales earnings dashboard
 * (Riwayat Komisi) and the company-wide sales performance report (Laporan)
 * — one place computing "this month", "6-month trend", "potential", and
 * "who earned what" so both pages read the same numbers the same way.
 */
class CommissionReportService
{
    public function __construct(private readonly CommissionService $commissionService) {}

    /**
     * Total commission earned per month for the last 6 months (this month
     * included), split into paid vs still-pending — the trend chart.
     *
     * @param  Builder<Commission>  $commissionsQuery
     * @return array<int, array{label: string, period: string, paid: float, pending: float}>
     */
    public function monthlyTrend(Builder $commissionsQuery): array
    {
        $months = collect(range(5, 0))->map(fn (int $i) => Carbon::now()->subMonthsNoOverflow($i));

        $buckets = $this->commissionBuckets(
            $commissionsQuery,
            $months->first()->copy()->startOfMonth(),
            $months->last()->copy()->endOfMonth(),
            7,
        );

        return $months->map(fn (Carbon $month) => [
            'label' => $month->translatedFormat('M Y'),
            // "YYYY-MM", so a click on the bar can filter that month.
            'period' => $month->format('Y-m'),
            ...($buckets[$month->format('Y-m')] ?? ['paid' => 0.0, 'pending' => 0.0]),
        ])->values()->all();
    }

    /**
     * Paid and pending commission totals per bucket in a single query. The
     * bucket is the leading `$keyLength` characters of the stored timestamp
     * ("YYYY-MM" = 7, "YYYY-MM-DD" = 10), so it matches the database's own
     * calendar rather than any PHP timezone conversion.
     *
     * @param  Builder<Commission>  $commissionsQuery
     * @return array<string, array{paid: float, pending: float}>
     */
    private function commissionBuckets(Builder $commissionsQuery, Carbon $start, Carbon $end, int $keyLength): array
    {
        $buckets = [];

        (clone $commissionsQuery)
            ->whereBetween('created_at', [$start, $end])
            ->toBase()
            ->get(['created_at', 'amount', 'status'])
            ->each(function (object $row) use (&$buckets, $keyLength): void {
                $key = substr((string) $row->created_at, 0, $keyLength);
                $status = $row->status === 'paid' ? 'paid' : ($row->status === 'pending' ? 'pending' : null);

                if ($status === null) {
                    return;
                }

                $buckets[$key] ??= ['paid' => 0.0, 'pending' => 0.0];
                $buckets[$key][$status] += (float) $row->amount;
            });

        return $buckets;
    }

    /**
     * Revenue (invoices actually paid) per bucket in a single query, bucketed
     * the same way as {@see commissionBuckets()} but on `paid_at`.
     *
     * @return array<string, float>
     */
    private function revenueBuckets(Carbon $start, Carbon $end, int $keyLength): array
    {
        $buckets = [];

        Invoice::query()
            ->where('status', 'paid')
            ->whereBetween('paid_at', [$start, $end])
            ->toBase()
            ->get(['paid_at', 'amount'])
            ->each(function (object $row) use (&$buckets, $keyLength): void {
                $key = substr((string) $row->paid_at, 0, $keyLength);
                $buckets[$key] = ($buckets[$key] ?? 0.0) + (float) $row->amount;
            });

        return $buckets;
    }

    /**
     * The report page's trend chart: 12 months of a given year, or — once
     * drilled into a specific month — every day of that month instead.
     *
     * @param  Builder<Commission>  $commissionsQuery
     * @return array<int, array{label: string, paid: float, pending: float}>
     */
    public function periodTrend(Builder $commissionsQuery, int $year, ?int $month): array
    {
        return $month === null
            ? $this->yearlyTrend($commissionsQuery, $year)
            : $this->dailyTrend($commissionsQuery, $year, $month);
    }

    /**
     * @param  Builder<Commission>  $commissionsQuery
     * @return array<int, array{label: string, paid: float, pending: float}>
     */
    private function yearlyTrend(Builder $commissionsQuery, int $year): array
    {
        $start = Carbon::create($year, 1, 1)->startOfYear();
        $buckets = $this->commissionBuckets($commissionsQuery, $start, $start->copy()->endOfYear(), 7);

        return collect(range(1, 12))->map(fn (int $month) => [
            'label' => Carbon::create($year, $month, 1)->translatedFormat('M'),
            ...($buckets[sprintf('%04d-%02d', $year, $month)] ?? ['paid' => 0.0, 'pending' => 0.0]),
        ])->values()->all();
    }

    /**
     * @param  Builder<Commission>  $commissionsQuery
     * @return array<int, array{label: string, paid: float, pending: float}>
     */
    private function dailyTrend(Builder $commissionsQuery, int $year, int $month): array
    {
        $start = Carbon::create($year, $month, 1)->startOfMonth();
        $buckets = $this->commissionBuckets($commissionsQuery, $start, $start->copy()->endOfMonth(), 10);

        return collect(range(1, $start->daysInMonth))->map(fn (int $day) => [
            'label' => (string) $day,
            ...($buckets[sprintf('%04d-%02d-%02d', $year, $month, $day)] ?? ['paid' => 0.0, 'pending' => 0.0]),
        ])->values()->all();
    }

    /**
     * The report page's revenue chart: 12 months of a given year, or —
     * once drilled into a specific month — every day of that month
     * instead. Revenue is counted when an invoice was actually paid
     * (paid_at), not the period it was billed for.
     *
     * @return array<int, array{label: string, paid: float, pending: float}>
     */
    public function revenueTrend(int $year, ?int $month): array
    {
        return $month === null
            ? $this->yearlyRevenueTrend($year)
            : $this->dailyRevenueTrend($year, $month);
    }

    /**
     * @return array<int, array{label: string, paid: float, pending: float}>
     */
    private function yearlyRevenueTrend(int $year): array
    {
        $start = Carbon::create($year, 1, 1)->startOfYear();
        $buckets = $this->revenueBuckets($start, $start->copy()->endOfYear(), 7);

        return collect(range(1, 12))->map(fn (int $month) => [
            'label' => Carbon::create($year, $month, 1)->translatedFormat('M'),
            'paid' => $buckets[sprintf('%04d-%02d', $year, $month)] ?? 0.0,
            'pending' => 0.0,
        ])->values()->all();
    }

    /**
     * @return array<int, array{label: string, paid: float, pending: float}>
     */
    private function dailyRevenueTrend(int $year, int $month): array
    {
        $start = Carbon::create($year, $month, 1)->startOfMonth();
        $buckets = $this->revenueBuckets($start, $start->copy()->endOfMonth(), 10);

        return collect(range(1, $start->daysInMonth))->map(fn (int $day) => [
            'label' => (string) $day,
            'paid' => $buckets[sprintf('%04d-%02d-%02d', $year, $month, $day)] ?? 0.0,
            'pending' => 0.0,
        ])->values()->all();
    }

    /**
     * Every year that has at least one commission, newest first, plus the
     * current year even if it has none yet — so the filter always has
     * somewhere sensible to land.
     *
     * @param  Builder<Commission>  $commissionsQuery
     * @return array<int, int>
     */
    public function availableYears(Builder $commissionsQuery): array
    {
        $earliest = (clone $commissionsQuery)->min('created_at');
        $from = $earliest ? Carbon::parse($earliest)->year : Carbon::now()->year;

        return range(Carbon::now()->year, $from);
    }

    /**
     * What would land this month if every not-yet-paid invoice due this
     * period got paid: for a specific sales, their own "self" cut on their
     * own clients' unpaid invoices, plus — as a kepala — their share (own
     * rate minus the referral's, see {@see KepalaCommissionShare}) on each
     * referral's clients' unpaid invoices. For admin (no $sales),
     * the company-wide total payout across every unpaid invoice.
     */
    public function estimatePotentialThisMonth(?Sales $sales): float
    {
        $now = Carbon::now();

        if (! $sales) {
            return $this->commissionService->estimateMonthlyTotal(
                Invoice::query()
                    ->where('period_month', $now->month)
                    ->where('period_year', $now->year)
                    ->where('status', '!=', 'paid')
                    ->where('amount', '>', 0)
                    ->get(['id', 'client_id']),
            );
        }

        $selfRule = $sales->commissionRules()->where('type', 'self')->first();

        $ownUnpaid = Invoice::query()
            ->where('period_month', $now->month)
            ->where('period_year', $now->year)
            ->where('status', '!=', 'paid')
            ->where('amount', '>', 0)
            ->whereHas('client', fn ($query) => $query->where('sales_id', $sales->id))
            ->get(['id', 'client_id']);

        $kepalaCut = 0.0;

        foreach ($sales->childSales()->with(['commissionRules' => fn ($query) => $query->where('type', 'self')])->get() as $referral) {
            $kepalaCut += $this->sumMonthlyFor(
                new KepalaCommissionShare($selfRule, $referral->commissionRules->first()),
                Invoice::query()
                    ->where('period_month', $now->month)
                    ->where('period_year', $now->year)
                    ->where('status', '!=', 'paid')
                    ->where('amount', '>', 0)
                    ->whereHas('client', fn ($query) => $query->where('sales_id', $referral->id))
                    ->get(['id', 'client_id']),
            );
        }

        return $this->sumMonthlyFor($selfRule, $ownUnpaid) + $kepalaCut;
    }

    /**
     * Monthly commission a rule would pay across these invoices, honouring
     * a "from the second payment" deal on clients' first invoices.
     *
     * @param  Collection<int, Invoice>  $invoices
     */
    private function sumMonthlyFor(SalesCommissionRule|KepalaCommissionShare|null $rule, Collection $invoices): float
    {
        if (! $rule || $invoices->isEmpty()) {
            return 0.0;
        }

        $firstInvoiceIds = $this->commissionService->firstInvoiceIds($invoices);

        return (float) $invoices->sum(
            fn (Invoice $invoice) => $rule->monthlyAmountFor($firstInvoiceIds->contains($invoice->id)),
        );
    }

    /**
     * Top N sales by commission earned this calendar month.
     *
     * @return array<int, array{name: string, total: float}>
     */
    public function leaderboard(int $limit = 5): array
    {
        $now = Carbon::now();

        return Commission::query()
            ->whereYear('created_at', $now->year)
            ->whereMonth('created_at', $now->month)
            ->selectRaw('sales_id, sum(amount) as total')
            ->groupBy('sales_id')
            ->orderByDesc('total')
            ->limit($limit)
            ->with('sales:id,name')
            ->get()
            ->map(fn ($row) => [
                'name' => $row->sales->name,
                'total' => (float) $row->getAttribute('total'),
            ])
            ->all();
    }

    /**
     * Per-referral commission totals for a kepala's own team — what each of
     * their direct referrals has earned (self + any referral overrides of
     * their own), all time. Null when this sales has no referrals of their
     * own (nothing to break down).
     *
     * @return array<int, array{name: string, total: float}>|null
     */
    public function teamBreakdown(Sales $sales): ?array
    {
        $children = $sales->childSales()->get(['id', 'name']);

        if ($children->isEmpty()) {
            return null;
        }

        $totals = Commission::query()
            ->whereIn('sales_id', $children->pluck('id'))
            ->selectRaw('sales_id, sum(amount) as total')
            ->groupBy('sales_id')
            ->pluck('total', 'sales_id');

        return $children
            ->map(fn (Sales $child) => [
                'name' => $child->name,
                'total' => (float) ($totals[$child->id] ?? 0),
            ])
            ->sortByDesc('total')
            ->values()
            ->all();
    }

    /**
     * This calendar month's revenue, commission, and setoran for a single
     * sales's own book of clients — the same "setoran" figure admins see
     * per-sales on the Laporan page, scoped down so a sales can see their
     * own without needing admin's company-wide view.
     *
     * @return array{revenue: float, commission: float, setoran: float}
     */
    public function setoranThisMonth(Sales $sales): array
    {
        $now = Carbon::now();

        // Only the commission earned on the clients whose money is in the
        // revenue: a kepala's share of a referral's client is earned on money
        // the referral collected, not this sales.
        $commission = (float) Commission::query()
            ->where('sales_id', $sales->id)
            ->whereHas('client', fn ($query) => $query->where('sales_id', $sales->id))
            ->whereYear('created_at', $now->year)
            ->whereMonth('created_at', $now->month)
            ->sum('amount');

        $revenue = (float) Invoice::query()
            ->where('status', 'paid')
            ->whereYear('paid_at', $now->year)
            ->whereMonth('paid_at', $now->month)
            ->whereHas('client', fn ($query) => $query->where('sales_id', $sales->id))
            ->sum('amount');

        return [
            'revenue' => $revenue,
            'commission' => $commission,
            'setoran' => $revenue - $commission,
        ];
    }

    /**
     * Every active sales's commission performance for the selected period
     * (a whole year, or one month within it), plus their all-time and
     * paid/pending totals — so admins can monitor the whole team at once,
     * including sales that earned nothing in the period (still listed, at
     * zero, rather than silently absent).
     *
     * @return array<int, array{id: int, name: string, clients_count: int, period_total: float, all_time: float, paid: float, pending: float, revenue: float, setoran: float}>
     */
    public function allSalesPerformance(int $year, ?int $month = null): array
    {
        $start = Carbon::create($year, $month ?? 1, 1)->startOfMonth();
        $end = $month === null ? $start->copy()->endOfYear() : $start->copy()->endOfMonth();

        // Three grouped queries for every sales at once, instead of two per sales.
        $commissionTotals = Commission::query()
            ->groupBy('sales_id')
            ->selectRaw('sales_id, sum(amount) as total')
            ->selectRaw("sum(case when status = 'paid' then amount else 0 end) as paid")
            ->selectRaw("sum(case when status = 'pending' then amount else 0 end) as pending")
            ->toBase()
            ->get()
            ->keyBy('sales_id');

        $periodTotals = Commission::query()
            ->whereBetween('created_at', [$start, $end])
            ->groupBy('sales_id')
            ->selectRaw('sales_id, sum(amount) as total')
            ->pluck('total', 'sales_id');

        // Revenue this sales's own clients actually paid in — invoices
        // settled within the selected period, regardless of which period the
        // invoice itself was billed for (a prepaid future month counts as
        // revenue when it's paid, not when it's due).
        $revenueTotals = Invoice::query()
            ->join('clients', 'clients.id', '=', 'invoices.client_id')
            ->where('invoices.status', 'paid')
            ->whereBetween('invoices.paid_at', [$start, $end])
            ->groupBy('clients.sales_id')
            ->selectRaw('clients.sales_id, sum(invoices.amount) as total')
            ->pluck('total', 'sales_id');

        return Sales::query()
            ->where('status', 'active')
            ->withCount('clients')
            ->orderBy('name')
            ->get(['id', 'name', 'status'])
            ->map(function (Sales $sales) use ($commissionTotals, $periodTotals, $revenueTotals) {
                $periodTotal = (float) ($periodTotals[$sales->id] ?? 0);
                $revenue = (float) ($revenueTotals[$sales->id] ?? 0);

                return [
                    'id' => $sales->id,
                    'name' => $sales->name,
                    'clients_count' => $sales->clients_count,
                    'period_total' => $periodTotal,
                    'all_time' => (float) ($commissionTotals[$sales->id]->total ?? 0),
                    'paid' => (float) ($commissionTotals[$sales->id]->paid ?? 0),
                    'pending' => (float) ($commissionTotals[$sales->id]->pending ?? 0),
                    'revenue' => $revenue,
                    // What the business actually nets from this sales's book
                    // this period once their commission is paid out.
                    'setoran' => $revenue - $periodTotal,
                ];
            })
            ->sortByDesc('period_total')
            ->values()
            ->all();
    }
}
