<?php

namespace App\Http\Controllers\Billing;

use App\Http\Controllers\Billing\Concerns\LoadsInvoiceClientDetails;
use App\Http\Controllers\Concerns\ReadsTableQuery;
use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Models\CollectorList;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Sales;
use App\Models\User;
use App\Services\CommissionService;
use App\Services\InvoiceMonitorService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

class CollectorController extends Controller
{
    use LoadsInvoiceClientDetails;
    use ReadsTableQuery;

    public function __construct(
        private readonly CommissionService $commissionService,
        private readonly InvoiceMonitorService $monitorService,
    ) {}

    /** What the list shows: due soon (default), every unpaid, paid, or all. */
    private const VIEWS = ['due', 'unpaid', 'paid', 'any'];

    private const SORTS = ['client', 'village', 'sales', 'period', 'amount', 'due_date'];

    /** Clients with no village filled in. */
    private const NO_VILLAGE = '__none';

    /**
     * The collector's bills: one page of them filtered, searched and sorted
     * in the database, an overview over the same scope (summary, trend,
     * aging, biggest debtors, per village) and their own cash figures.
     * Same rules as the Invoice page: Rp0 bills are left out and what is
     * owed is the balance after partial payments.
     */
    public function index(Request $request): Response
    {
        $user = $request->user();
        $seesAllLists = $user->can('collector.view_all');
        $filters = $this->collectorFilters($request, $seesAllLists);

        $scoped = function (array $except = []) use ($user, $seesAllLists, $filters): Builder {
            $query = Invoice::query()->where('invoices.amount', '>', 0);
            $this->applyCollectorScope($query, $user, $seesAllLists);
            $this->applyCollectorFilters($query, $filters, $except);

            return $query;
        };

        $list = $scoped();
        $this->applyView($list, $filters);
        $this->applyCollectorSort($list, $filters['sort'], $filters['direction']);

        // Cash this user took in person; backfilled "data lama" payments
        // were entered by an admin and never passed through their hands.
        $ownCash = fn () => Payment::query()
            ->where('method', 'cash')
            ->where('is_history', false)
            ->when(! $seesAllLists, fn ($query) => $query->where('collector_id', $user->id));

        $now = Carbon::now();

        $invoices = $list
            ->with($this->clientDetailRelations())
            ->withSum('payments as paid_amount', 'amount')
            ->paginate($filters['per_page'])
            ->withQueryString();

        return Inertia::render('collector/Index', [
            'invoices' => $invoices,
            'commissionByInvoice' => $user->sales ? $this->commissionPerBill($user->sales, $invoices->getCollection()) : null,
            'firstJoinInvoiceIds' => $this->firstJoinInvoiceIds($invoices->getCollection()),
            'filters' => $filters,
            'seesAllLists' => $seesAllLists,
            // The overview follows period, village, sales and search; the
            // view and aging pick only narrow the table.
            'monitor' => fn (): array => $this->monitorService->build(
                fn (array $except): Builder => $scoped($except),
                $filters['period'],
            ),
            'villages' => fn (): array => $this->villageBreakdown($scoped(['village'])),
            'stats' => fn (): array => [
                'cash_this_month' => (float) $ownCash()
                    ->whereYear('paid_at', $now->year)
                    ->whereMonth('paid_at', $now->month)
                    ->sum('amount'),
                // Cash and clients' transfers to their own account alike.
                'held_cash' => (float) Payment::query()
                    ->undepositedCash()
                    ->when(! $seesAllLists, fn ($query) => $query->where('collector_id', $user->id))
                    ->sum('amount'),
                // Only a sales earns commission: their own, by the Aturan
                // Komisi, on the unpaid bills of this overview.
                'estimated_commission' => $user->sales
                    ? $this->commissionService->estimateEarningsFor(
                        $user->sales,
                        $scoped()->where('invoices.status', '<>', 'paid')->get(['invoices.id', 'invoices.client_id', 'invoices.amount']),
                    )
                    : null,
            ],
            'filterOptions' => fn (): array => $this->collectorFilterOptions($scoped(['period', 'sales_id', 'client', 'collector', 'village', 'search']), $seesAllLists),
        ]);
    }

    /**
     * The bills on the page that are their client's very first one: a new
     * ("first join") customer.
     *
     * @param  Collection<int, Invoice>  $bills
     * @return list<int>
     */
    private function firstJoinInvoiceIds(Collection $bills): array
    {
        $firstIdByClient = Invoice::query()
            ->whereIn('client_id', $bills->pluck('client_id')->unique())
            ->groupBy('client_id')
            ->selectRaw('client_id, min(id) as first_id')
            ->pluck('first_id', 'client_id');

        return $bills
            ->filter(fn (Invoice $bill): bool => (int) ($firstIdByClient[$bill->client_id] ?? 0) === $bill->id)
            ->pluck('id')
            ->values()
            ->all();
    }

    /**
     * What the viewer earns from each bill on the page: the estimate by the
     * Aturan Komisi for an unpaid one, the commission on record for a paid one.
     *
     * @param  Collection<int, Invoice>  $bills
     * @return array<int, array{amount: float, earned: bool}>
     */
    private function commissionPerBill(Sales $sales, Collection $bills): array
    {
        $paid = new EloquentCollection($bills->where('status', 'paid')->values()->all());
        $unpaid = new EloquentCollection($bills->where('status', '!=', 'paid')->values()->all());

        $result = [];

        foreach ($this->commissionService->estimatePerInvoice($sales, $unpaid) as $id => $amount) {
            $result[$id] = ['amount' => $amount, 'earned' => false];
        }

        foreach ($this->commissionService->earnedPerInvoice($sales, $paid) as $id => $amount) {
            $result[$id] = ['amount' => $amount, 'earned' => true];
        }

        return $result;
    }

    /**
     * @return array{search: string|null, view: string, period: string|null, village: string|null, sales_id: int|null, client: int|null, collector: int|null, aging: string|null, sort: string, direction: 'asc'|'desc', per_page: int}
     */
    private function collectorFilters(Request $request, bool $seesAllLists): array
    {
        [$sort, $direction] = $this->sorting($request, self::SORTS, 'due_date', 'asc');

        $view = $request->query('view');
        $period = $request->query('period');
        $village = $request->query('village');
        $salesId = $request->query('sales_id');
        $clientId = $request->query('client');
        $collector = $request->query('collector');
        $aging = $request->query('aging');

        return [
            'search' => $this->searchTerm($request),
            'view' => in_array($view, self::VIEWS, true) ? $view : 'due',
            'period' => is_string($period) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $period) === 1 ? $period : null,
            'village' => is_string($village) && trim($village) !== '' ? mb_substr(trim($village), 0, 100) : null,
            'sales_id' => is_string($salesId) && ctype_digit($salesId) ? (int) $salesId : null,
            'client' => is_string($clientId) && ctype_digit($clientId) ? (int) $clientId : null,
            // Only someone seeing every list can narrow to one collector.
            'collector' => $seesAllLists && is_string($collector) && ctype_digit($collector) ? (int) $collector : null,
            'aging' => in_array($aging, InvoiceMonitorService::agingBucketKeys(), true) ? $aging : null,
            'sort' => $sort,
            'direction' => $direction,
            'per_page' => $this->perPage($request),
        ];
    }

    /**
     * A collector sees the bills of the clients on their own lists.
     *
     * @param  Builder<Invoice>  $query
     */
    private function applyCollectorScope(Builder $query, User $user, bool $seesAllLists): void
    {
        $query->when(! $seesAllLists, fn (Builder $query) => $query->whereHas(
            'client.collectorList',
            fn (Builder $list) => $list->where('collector_id', $user->id),
        ));
    }

    /**
     * @param  Builder<Invoice>  $query
     * @param  array{search: string|null, period: string|null, village: string|null, sales_id: int|null, client: int|null, collector: int|null}  $filters
     * @param  list<string>  $except  Filters to leave out (e.g. the trend ignores the period).
     */
    private function applyCollectorFilters(Builder $query, array $filters, array $except = []): void
    {
        $filters = array_merge($filters, array_fill_keys($except, null));

        $query
            ->when($filters['search'], function (Builder $query, string $search): void {
                $pattern = $this->likePattern($search);

                $query->whereHas('client', fn (Builder $client) => $client->where(function (Builder $client) use ($search, $pattern): void {
                    $client->where('name', 'like', $pattern)
                        ->orWhere('phone', 'like', $pattern)
                        ->orWhere('address', 'like', $pattern)
                        ->orWhere('village', 'like', $pattern)
                        ->orWhereHas('sales', fn (Builder $sales) => $sales->where('name', 'like', $pattern));

                    if (ctype_digit($search)) {
                        $client->orWhere('id', (int) $search);
                    }
                }));
            })
            ->when($filters['period'], function (Builder $query, string $period): void {
                [$year, $month] = array_map('intval', explode('-', $period));

                $query->where('invoices.period_year', $year)->where('invoices.period_month', $month);
            })
            ->when($filters['village'], fn (Builder $query, string $village) => $query->whereHas(
                'client',
                fn (Builder $client) => $village === self::NO_VILLAGE
                    ? $client->where(fn (Builder $client) => $client->whereNull('village')->orWhere('village', ''))
                    : $client->where('village', $village),
            ))
            ->when($filters['sales_id'], fn (Builder $query, int $salesId) => $query->whereHas('client', fn (Builder $client) => $client->where('sales_id', $salesId)))
            ->when($filters['client'], fn (Builder $query, int $clientId) => $query->where('invoices.client_id', $clientId))
            ->when($filters['collector'], fn (Builder $query, int $collectorId) => $query->whereHas(
                'client.collectorList',
                fn (Builder $list) => $list->where('collector_id', $collectorId),
            ));
    }

    /**
     * The list's own narrowing: which bills (due soon, unpaid, paid, all)
     * and, from a click on the aging chart, how late.
     *
     * @param  Builder<Invoice>  $query
     * @param  array{view: string, aging: string|null}  $filters
     */
    private function applyView(Builder $query, array $filters): void
    {
        match ($filters['view']) {
            // On its collection date: a bill moved after a failed visit
            // waits for the agreed day.
            'due' => $query->where('invoices.status', '<>', 'paid')
                ->whereRaw('date(coalesce(invoices.collect_on, invoices.due_date)) <= ?', [Carbon::today()->addDays(3)->toDateString()]),
            'unpaid' => $query->where('invoices.status', '<>', 'paid'),
            'paid' => $query->where('invoices.status', 'paid'),
            default => null,
        };

        if ($filters['aging']) {
            $this->monitorService->applyAgingBucket($query, $filters['aging']);
        }
    }

    /**
     * @param  Builder<Invoice>  $query
     * @param  'asc'|'desc'  $direction
     */
    private function applyCollectorSort(Builder $query, string $sort, string $direction): void
    {
        $paid = '(select coalesce(sum(payments.amount), 0) from payments where payments.invoice_id = invoices.id)';

        match ($sort) {
            'client' => $query->orderBy(Client::query()->select('name')->whereColumn('clients.id', 'invoices.client_id'), $direction),
            'village' => $query->orderBy(Client::query()->select('village')->whereColumn('clients.id', 'invoices.client_id'), $direction),
            'sales' => $query->orderBy(
                Sales::query()->select('sales.name')
                    ->join('clients', 'clients.sales_id', '=', 'sales.id')
                    ->whereColumn('clients.id', 'invoices.client_id'),
                $direction,
            ),
            'period' => $query->orderBy('invoices.period_year', $direction)->orderBy('invoices.period_month', $direction),
            // What is left to collect.
            'amount' => $query->orderByRaw("invoices.amount - {$paid} {$direction}"),
            default => $query->orderBy('invoices.due_date', $direction),
        };

        $query->orderBy('invoices.id', $direction);
    }

    /**
     * Bills and what is still owed per village, most owed first, so a
     * collector can plan one trip per village.
     *
     * @param  Builder<Invoice>  $query
     * @return list<array{village: string, count: int, unpaid_count: int, outstanding: float}>
     */
    private function villageBreakdown(Builder $query): array
    {
        $paid = '(select coalesce(sum(payments.amount), 0) from payments where payments.invoice_id = invoices.id)';

        return $query->toBase()
            ->join('clients', 'clients.id', '=', 'invoices.client_id')
            ->groupBy('clients.village')
            ->selectRaw('clients.village as village, count(*) as invoice_count')
            ->selectRaw("coalesce(sum(case when invoices.status <> 'paid' then 1 else 0 end), 0) as unpaid_count")
            ->selectRaw("coalesce(sum(case when invoices.status <> 'paid' then invoices.amount - {$paid} else 0 end), 0) as outstanding")
            ->get()
            ->map(fn (object $row): array => [
                'village' => filled($row->village) ? (string) $row->village : self::NO_VILLAGE,
                'count' => (int) $row->invoice_count,
                'unpaid_count' => (int) $row->unpaid_count,
                'outstanding' => max(0.0, (float) $row->outstanding),
            ])
            // Two "no village" rows (null and '') become one.
            ->groupBy('village')
            ->map(fn ($rows, string $village): array => [
                'village' => $village,
                'count' => $rows->sum('count'),
                'unpaid_count' => $rows->sum('unpaid_count'),
                'outstanding' => (float) $rows->sum('outstanding'),
            ])
            ->sortByDesc('outstanding')
            ->values()
            ->all();
    }

    /**
     * Choices for the filter dropdowns, from the collector's own bills.
     *
     * @param  Builder<Invoice>  $query
     * @return array{periods: list<string>, sales: list<array{id: int, name: string}>, clients: list<array{id: int, name: string, village: string|null}>, collectors: list<array{id: int, name: string}>}
     */
    private function collectorFilterOptions(Builder $query, bool $seesAllLists): array
    {
        $periods = (clone $query)->toBase()
            ->select(['invoices.period_year', 'invoices.period_month'])
            ->distinct()
            ->orderByDesc('invoices.period_year')
            ->orderByDesc('invoices.period_month')
            ->get()
            ->map(fn (object $row): string => sprintf('%04d-%02d', $row->period_year, $row->period_month))
            ->values()
            ->all();

        $salesIds = (clone $query)->toBase()
            ->join('clients', 'clients.id', '=', 'invoices.client_id')
            ->distinct()
            ->pluck('clients.sales_id')
            ->filter();

        // Every client with a bill in scope, for the searchable client picker.
        $clients = (clone $query)->toBase()
            ->join('clients', 'clients.id', '=', 'invoices.client_id')
            ->distinct()
            ->orderBy('clients.name')
            ->get(['clients.id', 'clients.name', 'clients.village'])
            ->map(fn (object $row): array => [
                'id' => (int) $row->id,
                'name' => (string) $row->name,
                'village' => filled($row->village) ? (string) $row->village : null,
            ])
            ->all();

        $collectors = $seesAllLists
            ? User::query()
                ->whereIn('id', CollectorList::query()->whereNotNull('collector_id')->select('collector_id'))
                ->orderBy('name')
                ->get(['id', 'name'])
                ->map(fn (User $collector): array => ['id' => $collector->id, 'name' => $collector->name])
                ->all()
            : [];

        return [
            'periods' => $periods,
            'sales' => Sales::query()->whereKey($salesIds)->orderBy('name')->get(['id', 'name'])
                ->map(fn (Sales $sales): array => ['id' => $sales->id, 'name' => $sales->name])
                ->all(),
            'clients' => $clients,
            'collectors' => $collectors,
        ];
    }

    /**
     * The month's collection per collector — billed, collected, still owed —
     * next to the cash they took in person and what of it reached the office,
     * plus the cash still in their hands (any month) and the deposits
     * received. Same rules as the Invoice page: Rp0 bills are left out, what
     * is owed is the balance after partial payments, and backfilled "data
     * lama" payments are not anyone's cash.
     */
    public function recap(Request $request): Response
    {
        $user = $request->user();
        $seesAllLists = $user->can('collector.view_all');
        $now = Carbon::now();

        $year = (int) $request->query('year', (string) $now->year);
        $month = (int) $request->query('month', (string) $now->month);
        $month = $month >= 1 && $month <= 12 ? $month : $now->month;
        $collectorParam = $request->query('collector');
        // Only someone seeing every list can narrow to one collector.
        $collectorId = $seesAllLists && is_string($collectorParam) && ctype_digit($collectorParam) ? (int) $collectorParam : null;
        $ownCollectorId = $seesAllLists ? $collectorId : $user->id;

        $start = Carbon::create($year, $month, 1)->startOfMonth();
        $end = $start->copy()->endOfMonth();

        $invoices = Invoice::query()
            ->where('period_year', $year)
            ->where('period_month', $month)
            ->where('amount', '>', 0)
            ->when($ownCollectorId, fn ($query, int $id) => $query->whereHas(
                'client.collectorList',
                fn ($list) => $list->where('collector_id', $id),
            ))
            ->with('client.collectorList.collector:id,name')
            ->withSum('payments as paid_amount', 'amount')
            ->get(['id', 'client_id', 'status', 'amount']);

        // Money taken by a collector: cash, or a transfer to their own account.
        $liveCash = fn () => Payment::query()
            ->whereIn('method', Payment::HELD_METHODS)
            ->where('is_history', false)
            ->whereNotNull('collector_id')
            ->where('held_by', Payment::HELD_BY_COLLECTOR)
            ->when($ownCollectorId, fn ($query, int $id) => $query->where('collector_id', $id));

        $monthCash = $liveCash()
            ->whereBetween('paid_at', [$start, $end])
            ->with('collector:id,name')
            ->get(['id', 'collector_id', 'amount', 'paid_at', 'deposited_at']);

        $heldCash = $liveCash()
            ->whereNull('deposited_at')
            ->with(['collector:id,name', 'invoice:id,client_id,period_month,period_year', 'invoice.client:id,name,village'])
            ->orderBy('paid_at')
            ->get(['id', 'invoice_id', 'collector_id', 'amount', 'paid_at', 'reference']);

        $names = $invoices
            ->map(fn (Invoice $invoice) => $invoice->client->collectorList?->collector)
            ->merge($monthCash->map(fn (Payment $payment) => $payment->collector))
            ->merge($heldCash->map(fn (Payment $payment) => $payment->collector))
            ->filter()
            ->mapWithKeys(fn ($collector) => [$collector->id => $collector->name]);

        $invoicesByCollector = $invoices->groupBy(fn (Invoice $invoice) => $invoice->client->collectorList?->collector_id ?? 0);
        $cashByCollector = $monthCash->groupBy('collector_id');
        $heldByCollector = $heldCash->groupBy('collector_id');

        $owed = fn (Invoice $invoice): float => max(0.0, (float) $invoice->amount - (float) $invoice->paid_amount);

        $rows = $invoicesByCollector->keys()
            ->merge($cashByCollector->keys())
            ->merge($heldByCollector->keys())
            ->unique()
            ->map(function (int $id) use ($invoicesByCollector, $cashByCollector, $heldByCollector, $names, $owed): array {
                $bills = $invoicesByCollector->get($id, collect());
                $cash = $cashByCollector->get($id, collect());
                $held = $heldByCollector->get($id, collect());
                $paid = $bills->where('status', 'paid');
                $unpaid = $bills->where('status', '!=', 'paid');
                $billed = (float) $bills->sum('amount');
                $collected = (float) $bills->sum(fn (Invoice $invoice): float => min((float) $invoice->amount, (float) $invoice->paid_amount));

                return [
                    'collector_id' => $id ?: null,
                    'collector_name' => $id ? ($names[$id] ?? '-') : 'Belum ditugaskan',
                    'invoices_count' => $bills->count(),
                    'invoices_total' => $billed,
                    'paid_count' => $paid->count(),
                    'paid_total' => (float) $paid->sum('amount'),
                    'collected_total' => $collected,
                    'unpaid_count' => $unpaid->count(),
                    'unpaid_total' => (float) $unpaid->sum($owed),
                    'rate' => $billed > 0 ? round($collected / $billed * 100, 1) : null,
                    'cash_count' => $cash->count(),
                    'cash_total' => (float) $cash->sum('amount'),
                    'cash_deposited' => (float) $cash->whereNotNull('deposited_at')->sum('amount'),
                    'held_total' => (float) $held->sum('amount'),
                ];
            })
            ->sortBy(fn (array $row) => [$row['collector_id'] === null ? 1 : 0, $row['collector_name']])
            ->values();

        // Cash taken per day of the month, split by whether it reached the office.
        $daily = collect(range(1, $start->daysInMonth))->map(function (int $day) use ($monthCash, $year, $month): array {
            $ofDay = $monthCash->filter(fn (Payment $payment): bool => $payment->paid_at->day === $day);

            return [
                'label' => (string) $day,
                'date' => sprintf('%04d-%02d-%02d', $year, $month, $day),
                'deposited' => (float) $ofDay->whereNotNull('deposited_at')->sum('amount'),
                'held' => (float) $ofDay->whereNull('deposited_at')->sum('amount'),
            ];
        })->values();

        // Cash still held, whatever month it was taken in.
        $undeposited = $heldByCollector
            ->map(fn ($payments, $id) => [
                'collector_id' => (int) $id,
                'collector_name' => $names[$id] ?? '-',
                'count' => $payments->count(),
                'total' => (float) $payments->sum('amount'),
                'oldest_paid_at' => $payments->min('paid_at')?->toIso8601String(),
                'payments' => $payments->map(fn (Payment $payment): array => [
                    'id' => $payment->id,
                    'client' => $payment->invoice?->client?->name ?? '-',
                    'village' => $payment->invoice?->client?->village,
                    'period_month' => $payment->invoice?->period_month,
                    'period_year' => $payment->invoice?->period_year,
                    'amount' => (float) $payment->amount,
                    'paid_at' => $payment->paid_at->toIso8601String(),
                    'reference' => $payment->reference,
                ])->values(),
            ])
            ->sortByDesc('total')
            ->values();

        // Deposits received in the month: one entry per hand-over.
        $deposits = $liveCash()
            ->whereNotNull('deposited_at')
            ->whereBetween('deposited_at', [$start, $end])
            ->with(['collector:id,name', 'depositReceiver:id,name'])
            ->get(['id', 'collector_id', 'amount', 'deposited_at', 'deposit_received_by'])
            ->groupBy(fn (Payment $payment): string => $payment->collector_id.'|'.$payment->deposited_at->toIso8601String().'|'.$payment->deposit_received_by)
            ->map(fn ($payments) => [
                'key' => $payments->first()->collector_id.'-'.$payments->first()->deposited_at->timestamp,
                'collector_name' => $payments->first()->collector?->name ?? '-',
                'received_by' => $payments->first()->depositReceiver?->name ?? '-',
                'deposited_at' => $payments->first()->deposited_at->toIso8601String(),
                'count' => $payments->count(),
                'total' => (float) $payments->sum('amount'),
            ])
            ->sortByDesc('deposited_at')
            ->values();

        $earliestYear = (int) (Invoice::query()->min('period_year') ?? $now->year);

        return Inertia::render('collector/Recap', [
            'selectedYear' => $year,
            'selectedMonth' => $month,
            'selectedCollector' => $collectorId,
            'availableYears' => range(max($now->year, $year), min($earliestYear, $year)),
            'seesAllLists' => $seesAllLists,
            'collectorOptions' => $seesAllLists
                ? User::query()
                    ->whereIn('id', CollectorList::query()->whereNotNull('collector_id')->select('collector_id'))
                    ->orderBy('name')
                    ->get(['id', 'name'])
                : [],
            'rows' => $rows,
            'daily' => $daily,
            'undeposited' => $undeposited,
            'deposits' => $deposits,
            'canReceiveDeposits' => $user->can('collector.receive_deposits'),
        ]);
    }
}
