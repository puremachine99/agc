<?php

namespace App\Services;

use App\Models\Payment;
use App\Models\User;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * Aggregates behind the payment monitoring panel, computed in the database
 * over the payments matching the page filters.
 */
class PaymentMonitorService
{
    public const METHODS = ['cash', 'transfer', 'midtrans'];

    /** Ranges up to this many days are charted per day, longer ones per month. */
    private const DAILY_LIMIT_DAYS = 62;

    /** The due date of the invoice a payment settles. */
    private const DUE_DATE = '(select invoices.due_date from invoices where invoices.id = payments.invoice_id)';

    /**
     * Totals per method, cash still held by collectors and how many payments
     * came in on or before the invoice's due date.
     *
     * @param  Builder<Payment>  $query
     * @return array{total: float, count: int, average: float, cash: float, transfer: float, midtrans: float, cash_count: int, transfer_count: int, midtrans_count: int, held_cash: float, held_count: int, on_time_count: int, late_count: int}
     */
    public function stats(Builder $query): array
    {
        $dueDate = self::DUE_DATE;
        $base = $query->toBase()
            ->selectRaw('count(*) as payment_count, coalesce(sum(payments.amount), 0) as total');

        foreach (self::METHODS as $method) {
            $base->selectRaw("coalesce(sum(case when payments.method = ? then payments.amount else 0 end), 0) as {$method}_total", [$method])
                ->selectRaw("coalesce(sum(case when payments.method = ? then 1 else 0 end), 0) as {$method}_count", [$method]);
        }

        // Same rule as Payment::undepositedCash().
        $held = "payments.method in ('cash', 'transfer') and payments.collector_id is not null and payments.held_by = 'collector' and payments.is_history = ? and payments.deposited_at is null";

        $row = $base
            ->selectRaw("coalesce(sum(case when {$held} then payments.amount else 0 end), 0) as held_cash", [false])
            ->selectRaw("coalesce(sum(case when {$held} then 1 else 0 end), 0) as held_count", [false])
            // date() on both sides: compares calendar days whatever time part is stored.
            ->selectRaw("coalesce(sum(case when date(payments.paid_at) <= date({$dueDate}) then 1 else 0 end), 0) as on_time_count")
            ->selectRaw("coalesce(sum(case when date(payments.paid_at) > date({$dueDate}) then 1 else 0 end), 0) as late_count")
            ->first();

        $count = (int) $row->payment_count;
        $total = (float) $row->total;

        return [
            'total' => $total,
            'count' => $count,
            'average' => $count > 0 ? round($total / $count) : 0.0,
            'cash' => (float) $row->cash_total,
            'transfer' => (float) $row->transfer_total,
            'midtrans' => (float) $row->midtrans_total,
            'cash_count' => (int) $row->cash_count,
            'transfer_count' => (int) $row->transfer_count,
            'midtrans_count' => (int) $row->midtrans_count,
            'held_cash' => (float) $row->held_cash,
            'held_count' => (int) $row->held_count,
            'on_time_count' => (int) $row->on_time_count,
            'late_count' => (int) $row->late_count,
        ];
    }

    /**
     * @param  Closure(list<string>): Builder<Payment>  $scoped  Payments matching the page filters except the named ones.
     * @return array{
     *     trend: array{granularity: 'day'|'month', points: list<array{label: string, from: string, to: string, cash: float, transfer: float, midtrans: float}>},
     *     collectors: list<array{id: int, name: string, count: int, amount: float}>
     * }
     */
    public function build(Closure $scoped, ?string $dateFrom, ?string $dateTo): array
    {
        return [
            'trend' => $this->trend($scoped(['date_from', 'date_to']), $dateFrom, $dateTo),
            'collectors' => $this->collectors($scoped(['collector'])),
        ];
    }

    /**
     * Money received per day (short ranges) or per month, split by method.
     * Without a date filter it covers the last twelve months.
     *
     * @param  Builder<Payment>  $query
     * @return array{granularity: 'day'|'month', points: list<array{label: string, from: string, to: string, cash: float, transfer: float, midtrans: float}>}
     */
    private function trend(Builder $query, ?string $dateFrom, ?string $dateTo): array
    {
        $end = $dateTo !== null ? Carbon::parse($dateTo) : Carbon::today();
        $start = $dateFrom !== null
            ? Carbon::parse($dateFrom)
            : $end->copy()->startOfMonth()->subMonths(11);

        $daily = $dateFrom !== null && $start->diffInDays($end) < self::DAILY_LIMIT_DAYS;

        $rows = $query->toBase()
            ->where('payments.paid_at', '>=', $start->copy()->startOfDay())
            ->where('payments.paid_at', '<', $end->copy()->addDay()->startOfDay())
            ->groupByRaw('date(payments.paid_at), payments.method')
            ->selectRaw('date(payments.paid_at) as paid_on, payments.method as method, coalesce(sum(payments.amount), 0) as total')
            ->get();

        $points = [];
        $cursor = $daily ? $start->copy() : $start->copy()->startOfMonth();

        while ($cursor->lte($end)) {
            $bucketStart = $cursor->copy();
            $bucketEnd = $daily ? $cursor->copy() : $cursor->copy()->endOfMonth()->min($end);
            $key = $daily ? $bucketStart->toDateString() : $bucketStart->format('Y-m');

            $point = [
                'label' => $daily ? $bucketStart->translatedFormat('j M') : $bucketStart->translatedFormat('M y'),
                'from' => $bucketStart->max($start)->toDateString(),
                'to' => $bucketEnd->toDateString(),
            ];

            foreach (self::METHODS as $method) {
                $point[$method] = (float) $rows
                    ->filter(fn (object $row): bool => $row->method === $method
                        && ($daily ? $row->paid_on === $key : str_starts_with($row->paid_on, $key)))
                    ->sum('total');
            }

            $points[] = $point;
            $daily ? $cursor->addDay() : $cursor->addMonth();
        }

        return ['granularity' => $daily ? 'day' : 'month', 'points' => $points];
    }

    /**
     * The six collectors who took in the most money.
     *
     * @param  Builder<Payment>  $query
     * @return list<array{id: int, name: string, count: int, amount: float}>
     */
    private function collectors(Builder $query): array
    {
        $rows = $query->toBase()
            ->whereNotNull('payments.collector_id')
            ->groupBy('payments.collector_id')
            ->selectRaw('payments.collector_id as collector_id, count(*) as payment_count, coalesce(sum(payments.amount), 0) as amount')
            ->orderByDesc('amount')
            ->limit(6)
            ->get();

        $names = User::query()->whereIn('id', $rows->pluck('collector_id'))->pluck('name', 'id');

        return $rows->map(fn (object $row): array => [
            'id' => (int) $row->collector_id,
            'name' => (string) ($names[$row->collector_id] ?? '-'),
            'count' => (int) $row->payment_count,
            'amount' => (float) $row->amount,
        ])->all();
    }
}
