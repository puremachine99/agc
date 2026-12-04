<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\LoadsClientDetail;
use App\Http\Controllers\Concerns\ReadsTableQuery;
use App\Http\Requests\MarkCommissionsPaidRequest;
use App\Models\Client;
use App\Models\Commission;
use App\Models\Sales;
use App\Notifications\CommissionPaid;
use App\Services\CommissionReportService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

class CommissionController extends Controller
{
    use LoadsClientDetail;
    use ReadsTableQuery;

    public function __construct(private readonly CommissionReportService $reports) {}

    public function index(Request $request): Response
    {
        $sales = $this->viewerSales($request);
        $salesIds = $this->visibleSalesIds($sales);

        $commissionsQuery = Commission::query()
            ->when($salesIds, fn ($query) => $query->whereIn('sales_id', $salesIds));

        $salesOptions = $this->salesOptions($salesIds);
        $filters = $this->filters($request, $salesOptions->modelKeys());

        $commissions = (clone $commissionsQuery)
            ->with([
                'sales:id,name',
                'client:id,name,sales_id,village',
                'client.sales:id,name',
                // The billing period a monthly commission was earned on.
                'invoice:id,period_month,period_year',
            ])
            ->tap(fn (Builder $query) => $this->applyFilters($query, $filters))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($filters['per_page'])
            ->withQueryString()
            ->through(fn (Commission $commission): Commission => $commission->setAttribute('month_key', $commission->created_at->format('Y-m')));

        return Inertia::render('sales/Commissions', [
            'commissions' => $commissions,
            'filters' => $filters,
            'monthTotals' => $this->monthTotals(clone $commissionsQuery, $filters, $commissions->getCollection()),
            'filteredTotals' => $this->filteredTotals(clone $commissionsQuery, $filters),
            'salesOptions' => $salesOptions->count() > 1 ? $salesOptions : null,
            'monthOptions' => $this->monthOptions(clone $commissionsQuery),
            'pendingTotal' => (float) (clone $commissionsQuery)->where('status', 'pending')->sum('amount'),
            'monthlyTrend' => $this->reports->monthlyTrend($commissionsQuery),
            // Both follow the other filters, so a click on them narrows the list.
            'typeBreakdown' => $this->typeBreakdown(clone $commissionsQuery, $filters),
            'salesBreakdown' => $salesOptions->count() > 1 ? $this->salesBreakdown(clone $commissionsQuery, $filters) : null,
            'potentialThisMonth' => $this->reports->estimatePotentialThisMonth($sales),
            'leaderboard' => $sales ? null : $this->reports->leaderboard(),
            'teamBreakdown' => $sales ? $this->reports->teamBreakdown($sales) : null,
            'setoranThisMonth' => $sales ? $this->reports->setoranThisMonth($sales) : null,
            'viewerSalesId' => $sales?->id,
        ]);
    }

    /**
     * Everything about one client of the commission list, for its detail
     * popup: profile, network, billing, payments and the commissions it
     * earned. A sales may only open clients their own team earns from.
     */
    public function client(Request $request, Client $client): JsonResponse
    {
        $salesIds = $this->visibleSalesIds($this->viewerSales($request));

        abort_if(
            $salesIds !== null
                && ! in_array($client->sales_id, $salesIds, true)
                && $client->commissions()->whereIn('sales_id', $salesIds)->doesntExist(),
            403,
        );

        return response()->json(['client' => $this->loadClientDetail($client, $salesIds)]);
    }

    /**
     * The viewer's own sales profile when they only see their team's
     * commissions; null for someone who sees everyone's.
     */
    private function viewerSales(Request $request): ?Sales
    {
        $user = $request->user();

        return $user->can('commissions.view_all') ? null : $user->sales;
    }

    /**
     * The sales whose commissions the viewer may see: themselves and their
     * referrals, or null for no restriction.
     *
     * @return list<int>|null
     */
    private function visibleSalesIds(?Sales $sales): ?array
    {
        return $sales
            ? [$sales->id, ...$sales->childSales()->pluck('id')->all()]
            : null;
    }

    /**
     * @param  array<int, int|string>  $allowedSalesIds
     * @return array{search: string|null, status: string|null, type: string|null, sales_id: int|null, month: string|null, history: string|null, per_page: int}
     */
    private function filters(Request $request, array $allowedSalesIds): array
    {
        $status = $request->query('status');
        $type = $request->query('type');
        $salesId = (int) $request->query('sales_id');
        $month = (string) $request->query('month');
        $history = $request->query('history');

        return [
            'search' => $this->searchTerm($request),
            'status' => in_array($status, ['pending', 'paid'], true) ? $status : null,
            'type' => in_array($type, ['first_join', 'monthly', 'first_join_monthly'], true) ? $type : null,
            'sales_id' => in_array($salesId, $allowedSalesIds, true) ? $salesId : null,
            'month' => preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month) === 1 ? $month : null,
            'history' => in_array($history, ['history', 'live'], true) ? $history : null,
            'per_page' => $this->perPage($request),
        ];
    }

    /**
     * Search matches the client, the sales that earned it, or the client's own sales.
     *
     * @param  Builder<Commission>  $query
     * @param  array{search: string|null, status: string|null, type: string|null, sales_id: int|null, month: string|null, history: string|null}  $filters
     */
    private function applyFilters(Builder $query, array $filters): void
    {
        $query
            ->when($filters['status'], fn (Builder $query, string $status) => $query->where('status', $status))
            ->when($filters['type'], fn (Builder $query, string $type) => $this->applyTypeFilter($query, $type))
            ->when($filters['sales_id'], fn (Builder $query, int $salesId) => $query->where('sales_id', $salesId))
            ->when($filters['history'], fn (Builder $query, string $history) => $query->where('is_history', $history === 'history'))
            ->when($filters['month'], function (Builder $query, string $month): void {
                $start = Carbon::createFromFormat('Y-m-d', $month.'-01')->startOfMonth();

                $query->whereBetween('created_at', [$start, $start->copy()->endOfMonth()]);
            })
            ->when($filters['search'], function (Builder $query, string $search): void {
                $pattern = $this->likePattern($search);

                $query->where(function (Builder $query) use ($pattern): void {
                    $query->whereHas('sales', fn (Builder $sales) => $sales->where('name', 'like', $pattern))
                        ->orWhereHas('client', fn (Builder $client) => $client
                            ->where('name', 'like', $pattern)
                            ->orWhereHas('sales', fn (Builder $sales) => $sales->where('name', 'like', $pattern)));
                });
            });
    }

    /**
     * Commission kinds as the list shows them: a client's first payment that
     * earned both a first-join fee and that month's commission (same client,
     * earner and date) is "first_join_monthly"; "first_join" and "monthly"
     * are the ones without such a partner.
     *
     * @param  Builder<Commission>  $query
     */
    private function applyTypeFilter(Builder $query, string $type): void
    {
        $hasPartner = fn (QueryBuilder $partner) => $partner
            ->from('commissions as partner')
            ->whereColumn('partner.client_id', 'commissions.client_id')
            ->whereColumn('partner.sales_id', 'commissions.sales_id')
            ->whereColumn('partner.created_at', 'commissions.created_at')
            ->whereColumn('partner.type', '!=', 'commissions.type');

        if ($type === 'first_join_monthly') {
            $query->whereExists($hasPartner);

            return;
        }

        $query->where('commissions.type', $type)->whereNotExists($hasPartner);
    }

    /**
     * The sales the viewer may filter by: everyone for an admin, otherwise
     * themselves and their referrals.
     *
     * @param  array<int, mixed>|null  $salesIds
     * @return EloquentCollection<int, Sales>
     */
    private function salesOptions(?array $salesIds): EloquentCollection
    {
        return Sales::query()
            ->when($salesIds, fn ($query) => $query->whereKey($salesIds))
            ->orderBy('name')
            ->get(['id', 'name']);
    }

    /**
     * Every month from the oldest commission up to now, newest first, as
     * "YYYY-MM" keys for the month filter.
     *
     * @param  Builder<Commission>  $query
     * @return list<string>
     */
    private function monthOptions(Builder $query): array
    {
        $oldest = $query->min('created_at');

        if ($oldest === null) {
            return [];
        }

        $months = [];
        $cursor = Carbon::now()->startOfMonth();
        $stop = Carbon::parse($oldest)->startOfMonth();

        while ($cursor->greaterThanOrEqualTo($stop)) {
            $months[] = $cursor->format('Y-m');
            $cursor->subMonth();
        }

        return $months;
    }

    /**
     * First-join vs monthly totals over every filter but the type one, with
     * how much of each is still unpaid.
     *
     * @param  Builder<Commission>  $query
     * @param  array{search: string|null, status: string|null, type: string|null, sales_id: int|null, month: string|null, history: string|null}  $filters
     * @return array{first_join: float, monthly: float, first_join_pending: float, monthly_pending: float, first_join_count: int, monthly_count: int}
     */
    private function typeBreakdown(Builder $query, array $filters): array
    {
        $this->applyFilters($query, [...$filters, 'type' => null]);

        $rows = $query->toBase()
            ->groupBy('type')
            ->selectRaw('type, count(*) as aggregate_count, sum(amount) as total')
            ->selectRaw("sum(case when status = 'pending' then amount else 0 end) as pending")
            ->get()
            ->keyBy('type');

        return [
            'first_join' => (float) ($rows['first_join']->total ?? 0),
            'monthly' => (float) ($rows['monthly']->total ?? 0),
            'first_join_pending' => (float) ($rows['first_join']->pending ?? 0),
            'monthly_pending' => (float) ($rows['monthly']->pending ?? 0),
            'first_join_count' => (int) ($rows['first_join']->aggregate_count ?? 0),
            'monthly_count' => (int) ($rows['monthly']->aggregate_count ?? 0),
        ];
    }

    /**
     * Commission per sales over every filter but the sales one, biggest
     * first, with what is still unpaid to each.
     *
     * @param  Builder<Commission>  $query
     * @param  array{search: string|null, status: string|null, type: string|null, sales_id: int|null, month: string|null, history: string|null}  $filters
     * @return list<array{id: int, name: string, count: int, total: float, pending: float}>
     */
    private function salesBreakdown(Builder $query, array $filters): array
    {
        $this->applyFilters($query, [...$filters, 'sales_id' => null]);

        $rows = $query->toBase()
            ->groupBy('sales_id')
            ->selectRaw('sales_id, count(*) as aggregate_count, sum(amount) as total')
            ->selectRaw("sum(case when status = 'pending' then amount else 0 end) as pending")
            ->orderByDesc('total')
            ->get();

        $names = Sales::query()->whereKey($rows->pluck('sales_id'))->pluck('name', 'id');

        return $rows->map(fn (object $row): array => [
            'id' => (int) $row->sales_id,
            'name' => (string) ($names[$row->sales_id] ?? '-'),
            'count' => (int) $row->aggregate_count,
            'total' => (float) $row->total,
            'pending' => (float) $row->pending,
        ])->all();
    }

    /**
     * Count and paid/pending sums of everything the current filters match,
     * across all pages.
     *
     * @param  Builder<Commission>  $query
     * @param  array{search: string|null, status: string|null, type: string|null, sales_id: int|null, month: string|null, history: string|null}  $filters
     * @return array{count: int, paid: float, pending: float}
     */
    private function filteredTotals(Builder $query, array $filters): array
    {
        $this->applyFilters($query, $filters);

        $rows = $query
            ->toBase()
            ->groupBy('status')
            ->selectRaw('status, count(*) as aggregate_count, sum(amount) as total')
            ->get()
            ->keyBy('status');

        return [
            'count' => (int) $rows->sum('aggregate_count'),
            'paid' => (float) ($rows['paid']->total ?? 0),
            'pending' => (float) ($rows['pending']->total ?? 0),
        ];
    }

    /**
     * Paid and pending totals of each month shown on this page, so the
     * month headers stay correct even when a month spans several pages.
     * Computed over the same filters as the list.
     *
     * @param  Builder<Commission>  $query
     * @param  array{search: string|null, status: string|null, type: string|null, sales_id: int|null, month: string|null, history: string|null}  $filters
     * @param  Collection<int, Commission>  $pageRows
     * @return array<string, array{paid: float, pending: float}>
     */
    private function monthTotals(Builder $query, array $filters, Collection $pageRows): array
    {
        $this->applyFilters($query, $filters);

        $totals = [];

        foreach ($pageRows->pluck('month_key')->unique() as $monthKey) {
            $start = Carbon::createFromFormat('Y-m-d', $monthKey.'-01')->startOfMonth();

            $rows = (clone $query)
                ->whereBetween('created_at', [$start, $start->copy()->endOfMonth()])
                ->groupBy('status')
                ->selectRaw('status, sum(amount) as total')
                ->pluck('total', 'status');

            $totals[$monthKey] = [
                'paid' => (float) ($rows['paid'] ?? 0),
                'pending' => (float) ($rows['pending'] ?? 0),
            ];
        }

        return $totals;
    }

    public function markPaid(Commission $commission): RedirectResponse
    {
        $commission->update(['status' => 'paid', 'paid_at' => Carbon::now()]);

        $commission->sales->user?->notify(new CommissionPaid($commission));

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Komisi ditandai sudah dibayar.']);

        return back();
    }

    /**
     * Mark several pending commissions as paid at once. Rows that are
     * already paid are skipped.
     */
    public function markManyPaid(MarkCommissionsPaidRequest $request): RedirectResponse
    {
        $commissions = Commission::query()
            ->whereKey($request->validated('commission_ids'))
            ->where('status', 'pending')
            ->with(['sales.user', 'client:id,name'])
            ->get();

        $now = Carbon::now();

        foreach ($commissions as $commission) {
            $commission->update(['status' => 'paid', 'paid_at' => $now]);

            $commission->sales->user?->notify(new CommissionPaid($commission));
        }

        $message = $commissions->isEmpty()
            ? 'Tidak ada komisi pending yang dipilih.'
            : sprintf('%d komisi sebesar Rp%s ditandai sudah dibayar.', $commissions->count(), number_format($commissions->sum('amount'), 0, ',', '.'));

        Inertia::flash('toast', ['type' => $commissions->isEmpty() ? 'info' : 'success', 'message' => $message]);

        return back();
    }
}
