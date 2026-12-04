<?php

namespace App\Services;

use App\Models\Client;
use App\Models\Invoice;
use App\Models\User;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * Aggregates behind the invoice monitoring panel. Every figure is computed
 * in the database over the invoices matching the page filters, so the
 * numbers always describe what the table below shows.
 *
 * "Paid" is the money actually received (sum of payments), so a partly paid
 * invoice counts its payments as paid and only the remainder as outstanding.
 */
class InvoiceMonitorService
{
    /** Payments received against the current invoice row. */
    private const PAID = '(select coalesce(sum(payments.amount), 0) from payments where payments.invoice_id = invoices.id)';

    /** The user holding the collection list of the invoice's client. */
    private const COLLECTOR = '(select collector_lists.collector_id from clients inner join collector_lists on collector_lists.id = clients.collector_list_id where clients.id = invoices.client_id)';

    /** @var array<string, array{label: string, from: int|null, to: int|null}> Days past due, inclusive. */
    private const AGING_BUCKETS = [
        'current' => ['label' => 'Belum jatuh tempo', 'from' => null, 'to' => 0],
        'd30' => ['label' => 'Telat 1–30 hari', 'from' => 1, 'to' => 30],
        'd60' => ['label' => 'Telat 31–60 hari', 'from' => 31, 'to' => 60],
        'd90' => ['label' => 'Telat 61–90 hari', 'from' => 61, 'to' => 90],
        'older' => ['label' => 'Telat > 90 hari', 'from' => 91, 'to' => null],
    ];

    /**
     * @param  Closure(list<string>): Builder<Invoice>  $scoped  Invoices matching the page filters except the named ones.
     * @param  string|null  $period  The filtered "YYYY-MM" period; the trend ends there (or this month).
     * @return array{
     *     summary: array{count: int, billed: float, paid: float, outstanding: float, collection_rate: float|null, paid_count: int, overdue_count: int, overdue_amount: float},
     *     trend: list<array{period: string, label: string, billed: float, paid: float, outstanding: float}>,
     *     statuses: list<array{status: string, count: int, amount: float}>,
     *     aging: list<array{key: string, label: string, count: int, amount: float}>,
     *     topDebtors: list<array{client_id: int, name: string, months: int, amount: float, oldest_due: string|null}>,
     *     collectors: list<array{id: int|null, name: string, count: int, billed: float, paid: float, outstanding: float, rate: float|null}>
     * }
     */
    public function build(Closure $scoped, ?string $period): array
    {
        return [
            'summary' => $this->summary($scoped([])),
            'trend' => $this->trend($scoped(['period', 'status', 'due']), $period),
            'statuses' => $this->statuses($scoped(['status'])),
            'aging' => $this->aging($scoped(['status', 'due'])),
            'topDebtors' => $this->topDebtors($scoped(['status', 'due'])),
            'collectors' => $this->collectors($scoped(['collector'])),
        ];
    }

    /**
     * @param  Builder<Invoice>  $query
     * @return array{count: int, billed: float, paid: float, outstanding: float, collection_rate: float|null, paid_count: int, overdue_count: int, overdue_amount: float}
     */
    private function summary(Builder $query): array
    {
        $today = Carbon::today()->toDateString();
        $paid = self::PAID;

        $row = $query->toBase()
            ->selectRaw('count(*) as invoice_count')
            ->selectRaw('coalesce(sum(invoices.amount), 0) as billed')
            ->selectRaw("coalesce(sum({$paid}), 0) as paid")
            ->selectRaw("coalesce(sum(case when invoices.status <> 'paid' then invoices.amount - {$paid} else 0 end), 0) as outstanding")
            ->selectRaw("coalesce(sum(case when invoices.status = 'paid' then 1 else 0 end), 0) as paid_count")
            ->selectRaw("coalesce(sum(case when invoices.status <> 'paid' and invoices.due_date < ? then 1 else 0 end), 0) as overdue_count", [$today])
            ->selectRaw("coalesce(sum(case when invoices.status <> 'paid' and invoices.due_date < ? then invoices.amount - {$paid} else 0 end), 0) as overdue_amount", [$today])
            ->first();

        $billed = (float) $row->billed;
        $paidTotal = (float) $row->paid;

        return [
            'count' => (int) $row->invoice_count,
            'billed' => $billed,
            'paid' => $paidTotal,
            'outstanding' => max(0.0, (float) $row->outstanding),
            'collection_rate' => $billed > 0 ? round(min($paidTotal, $billed) / $billed * 100, 1) : null,
            'paid_count' => (int) $row->paid_count,
            'overdue_count' => (int) $row->overdue_count,
            'overdue_amount' => max(0.0, (float) $row->overdue_amount),
        ];
    }

    /**
     * Twelve billing periods ending at the filtered period (or this month),
     * each split into what was received and what is still open.
     *
     * @param  Builder<Invoice>  $query
     * @return list<array{period: string, label: string, billed: float, paid: float, outstanding: float}>
     */
    private function trend(Builder $query, ?string $period): array
    {
        $end = Carbon::now()->startOfMonth();

        if ($period !== null) {
            [$year, $month] = array_map('intval', explode('-', $period));
            $end = Carbon::create($year, $month, 1);
        }

        $start = $end->copy()->subMonths(11);
        $paid = self::PAID;

        $rows = $query->toBase()
            ->whereRaw('invoices.period_year * 100 + invoices.period_month between ? and ?', [
                $start->year * 100 + $start->month,
                $end->year * 100 + $end->month,
            ])
            ->groupBy('invoices.period_year', 'invoices.period_month')
            ->selectRaw('invoices.period_year as period_year, invoices.period_month as period_month')
            ->selectRaw('coalesce(sum(invoices.amount), 0) as billed')
            ->selectRaw("coalesce(sum({$paid}), 0) as paid")
            ->get()
            ->keyBy(fn (object $row): string => sprintf('%04d-%02d', $row->period_year, $row->period_month));

        $points = [];

        for ($month = $start->copy(); $month->lte($end); $month->addMonth()) {
            $key = $month->format('Y-m');
            $billed = (float) ($rows[$key]->billed ?? 0);
            $received = min($billed, (float) ($rows[$key]->paid ?? 0));

            $points[] = [
                'period' => $key,
                'label' => $month->translatedFormat('M y'),
                'billed' => $billed,
                'paid' => $received,
                'outstanding' => $billed - $received,
            ];
        }

        return $points;
    }

    /**
     * @param  Builder<Invoice>  $query
     * @return list<array{status: string, count: int, amount: float}>
     */
    private function statuses(Builder $query): array
    {
        $rows = $query->toBase()
            ->groupBy('invoices.status')
            ->selectRaw('invoices.status as status, count(*) as invoice_count, coalesce(sum(invoices.amount), 0) as amount')
            ->get()
            ->keyBy('status');

        return array_map(fn (string $status): array => [
            'status' => $status,
            'count' => (int) ($rows[$status]->invoice_count ?? 0),
            'amount' => (float) ($rows[$status]->amount ?? 0),
        ], ['paid', 'unpaid', 'pending', 'failed']);
    }

    /**
     * Open balances grouped by how many days past the due date they are.
     *
     * @param  Builder<Invoice>  $query
     * @return list<array{key: string, label: string, count: int, amount: float}>
     */
    private function aging(Builder $query): array
    {
        $today = Carbon::today();
        $paid = self::PAID;
        $query = $query->toBase()->where('invoices.status', '<>', 'paid');

        foreach (self::AGING_BUCKETS as $key => $bucket) {
            [$condition, $bindings] = $this->agingCondition($today, $bucket['from'], $bucket['to']);

            $query->selectRaw("coalesce(sum(case when {$condition} then 1 else 0 end), 0) as {$key}_count", $bindings)
                ->selectRaw("coalesce(sum(case when {$condition} then invoices.amount - {$paid} else 0 end), 0) as {$key}_amount", $bindings);
        }

        $row = $query->first();

        return array_map(fn (string $key): array => [
            'key' => $key,
            'label' => self::AGING_BUCKETS[$key]['label'],
            'count' => (int) $row->{$key.'_count'},
            'amount' => max(0.0, (float) $row->{$key.'_amount'}),
        ], array_keys(self::AGING_BUCKETS));
    }

    /**
     * Narrow a query to the unpaid invoices of one aging bucket (see
     * {@see AGING_BUCKETS}), so a click on the aging chart can filter a list.
     *
     * @param  Builder<Invoice>  $query
     */
    public function applyAgingBucket(Builder $query, string $bucket): void
    {
        $range = self::AGING_BUCKETS[$bucket] ?? null;

        if ($range === null) {
            return;
        }

        [$condition, $bindings] = $this->agingCondition(Carbon::today(), $range['from'], $range['to']);

        $query->where('invoices.status', '<>', 'paid')->whereRaw($condition, $bindings);
    }

    /**
     * @return list<string>
     */
    public static function agingBucketKeys(): array
    {
        return array_keys(self::AGING_BUCKETS);
    }

    /**
     * A due-date range for "between $fromDays and $toDays days late",
     * expressed as plain date comparisons so it runs on any database.
     *
     * @return array{0: string, 1: list<string>}
     */
    private function agingCondition(Carbon $today, ?int $fromDays, ?int $toDays): array
    {
        $conditions = [];
        $bindings = [];

        if ($fromDays !== null) {
            // Late by at least $fromDays days: due before today − ($fromDays − 1).
            // Strict "<" keeps the boundary right when dates carry a time part.
            $conditions[] = 'invoices.due_date < ?';
            $bindings[] = $today->copy()->subDays($fromDays - 1)->toDateString();
        }

        if ($toDays !== null) {
            // Late by at most $toDays days: due on or after today − $toDays.
            $conditions[] = 'invoices.due_date >= ?';
            $bindings[] = $today->copy()->subDays($toDays)->toDateString();
        }

        return [implode(' and ', $conditions), $bindings];
    }

    /**
     * The five clients with the largest open balance.
     *
     * @param  Builder<Invoice>  $query
     * @return list<array{client_id: int, name: string, months: int, amount: float, oldest_due: string|null}>
     */
    private function topDebtors(Builder $query): array
    {
        $paid = self::PAID;

        $rows = $query->toBase()
            ->where('invoices.status', '<>', 'paid')
            ->groupBy('invoices.client_id')
            ->selectRaw('invoices.client_id as client_id, count(*) as months, min(invoices.due_date) as oldest_due')
            ->selectRaw("coalesce(sum(invoices.amount - {$paid}), 0) as amount")
            ->orderByDesc('amount')
            ->limit(5)
            ->get();

        $names = Client::query()->whereIn('id', $rows->pluck('client_id'))->pluck('name', 'id');

        return $rows->map(fn (object $row): array => [
            'client_id' => (int) $row->client_id,
            'name' => (string) ($names[$row->client_id] ?? '-'),
            'months' => (int) $row->months,
            'amount' => (float) $row->amount,
            'oldest_due' => $row->oldest_due !== null ? Carbon::parse($row->oldest_due)->toDateString() : null,
        ])->filter(fn (array $row): bool => $row['amount'] > 0)->values()->all();
    }

    /**
     * Billed vs received per collector, worst collection rate first, with
     * the clients that have no collector grouped as "Belum ditugaskan".
     *
     * @param  Builder<Invoice>  $query
     * @return list<array{id: int|null, name: string, count: int, billed: float, paid: float, outstanding: float, rate: float|null}>
     */
    private function collectors(Builder $query): array
    {
        $paid = self::PAID;
        $collector = self::COLLECTOR;

        $rows = $query->toBase()
            ->selectRaw("{$collector} as collector_id, count(*) as invoice_count")
            ->selectRaw('coalesce(sum(invoices.amount), 0) as billed')
            ->selectRaw("coalesce(sum({$paid}), 0) as paid")
            ->selectRaw("coalesce(sum(case when invoices.status <> 'paid' then invoices.amount - {$paid} else 0 end), 0) as outstanding")
            ->groupBy('collector_id')
            ->get();

        $names = User::query()->whereIn('id', $rows->pluck('collector_id')->filter())->pluck('name', 'id');

        return $rows->map(function (object $row) use ($names): array {
            $billed = (float) $row->billed;
            $received = (float) $row->paid;
            $id = $row->collector_id !== null ? (int) $row->collector_id : null;

            return [
                'id' => $id,
                'name' => $id !== null ? (string) ($names[$id] ?? '-') : 'Belum ditugaskan',
                'count' => (int) $row->invoice_count,
                'billed' => $billed,
                'paid' => $received,
                'outstanding' => max(0.0, (float) $row->outstanding),
                'rate' => $billed > 0 ? round(min($received, $billed) / $billed * 100, 1) : null,
            ];
        })->sortBy(fn (array $row): float => $row['rate'] ?? 101)->values()->all();
    }
}
