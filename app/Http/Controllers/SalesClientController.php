<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ReadsTableQuery;
use App\Http\Requests\StoreSalesClientRequest;
use App\Http\Requests\UpdateSalesClientRequest;
use App\Models\Client;
use App\Models\ClientPhoto;
use App\Models\Invoice;
use App\Models\Package;
use App\Models\Sales;
use App\Models\User;
use App\Notifications\NewClientRegistered;
use App\Services\BillingService;
use App\Services\ClientPhotoService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

class SalesClientController extends Controller
{
    public function __construct(
        private readonly ClientPhotoService $photos,
        private readonly BillingService $billing,
    ) {}

    use ReadsTableQuery;

    private const STATUSES = ['pending_installation', 'active', 'inactive', 'suspended'];

    /** Payment states of a chosen billing period: paid, unpaid, or not billed at all. */
    private const PAYMENTS = ['paid', 'unpaid', 'unbilled'];

    private const SORTS = ['name', 'package', 'status', 'joined_at'];

    /**
     * One page of the sales' own clients, searched, filtered and sorted in
     * the database. The payment history of a client is fetched when its
     * detail opens (see {@see show()}); photos stay on the row because the
     * edit form lists them.
     */
    public function index(Request $request): Response
    {
        $sales = $request->user()->sales;
        $filters = $this->filters($request);

        $query = Client::query()
            ->with([
                'sales:id,name',
                'package:id,name,speed_mbps,price',
                'odp:id,odc_id,code,name',
                'odp.odc:id,olt_id,code,name',
                'odp.odc.olt:id,code,name',
                'photos:id,client_id,foto_link',
            ])
            // A user without a linked sales profile has no clients, rather than an error.
            ->when($sales, fn (Builder $query) => $query->where('sales_id', $sales->id), fn (Builder $query) => $query->whereRaw('1 = 0'));

        $stats = $this->stats(clone $query);

        $this->applyFilters($query, $filters);
        $this->applySort($query, $filters['sort'], $filters['direction']);

        if ($filters['period']) {
            [$year, $month] = $this->periodParts($filters['period']);

            $query->with(['invoices' => fn ($invoices) => $invoices
                ->where('period_year', $year)
                ->where('period_month', $month)
                ->select(['id', 'client_id', 'period_year', 'period_month', 'amount', 'status', 'due_date', 'paid_at'])]);
        }

        return Inertia::render('sales/Clients', [
            'clients' => $query->paginate($filters['per_page'], [
                'id', 'sales_id', 'package_id', 'odp_id', 'name', 'phone',
                'address', 'village', 'district', 'city', 'province', 'latitude', 'longitude',
                'router_ip', 'status', 'billing_due_day', 'joined_at',
            ])->withQueryString()
                // Billing day and first bill, so the list itself is the evidence.
                ->through(fn (Client $client): Client => $client->setAttribute('billing_schedule', $this->billing->firstBillingSchedule($client))),
            'filters' => $filters,
            'stats' => $stats,
            'periodOptions' => fn () => $this->periodOptions($sales),
            'joinedOptions' => fn () => $sales ? $this->joinedOptions(Client::query()->where('sales_id', $sales->id)) : [],
            'packageOptions' => fn () => Package::query()->where('is_active', true)->availableTo($sales)->orderBy('name')->get(['id', 'name', 'speed_mbps', 'price']),
        ]);
    }

    /**
     * Invoices with their payments for the detail dialog, only for the
     * sales' own client.
     */
    public function show(Request $request, Client $client): JsonResponse
    {
        $this->authorizeOwnership($request, $client);

        $client->load([
            'invoices' => fn ($query) => $query
                ->orderByDesc('period_year')
                ->orderByDesc('period_month')
                ->with('payments:id,invoice_id,method,amount,paid_at'),
        ]);

        return response()->json(['invoices' => $client->invoices]);
    }

    /**
     * A payment filter without a period applies to this month.
     *
     * @return array{search: string|null, status: string|null, period: string|null, payment: string|null, joined: string|null, sort: string, direction: 'asc'|'desc', per_page: int}
     */
    private function filters(Request $request): array
    {
        [$sort, $direction] = $this->sorting($request, self::SORTS, 'name', 'asc');
        $status = $request->query('status');
        $period = $request->query('period');
        $payment = $request->query('payment');

        $period = is_string($period) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $period) === 1 ? $period : null;
        $payment = in_array($payment, self::PAYMENTS, true) ? $payment : null;

        return [
            'search' => $this->searchTerm($request),
            'status' => in_array($status, self::STATUSES, true) ? $status : null,
            'period' => $period ?? ($payment ? Carbon::now()->format('Y-m') : null),
            'payment' => $payment,
            'joined' => $this->joinedParam($request->query('joined')),
            'sort' => $sort,
            'direction' => $direction,
            'per_page' => $this->perPage($request),
        ];
    }

    /**
     * @param  Builder<Client>  $query
     * @param  array{search: string|null, status: string|null, period: string|null, payment: string|null, joined: string|null}  $filters
     */
    private function applyFilters(Builder $query, array $filters): void
    {
        if ($filters['period']) {
            [$year, $month] = $this->periodParts($filters['period']);

            // Only clients already installed by the end of that month: someone
            // who joined later was not a customer yet.
            $query->where(fn (Builder $client) => $client
                ->whereNull('joined_at')
                ->orWhere('joined_at', '<', Carbon::create($year, $month, 1)->addMonthNoOverflow()->toDateString()));
        }

        if ($filters['period'] && $filters['payment']) {
            [$year, $month] = $this->periodParts($filters['period']);
            $ofPeriod = fn (Builder $invoice) => $invoice->where('period_year', $year)->where('period_month', $month);

            match ($filters['payment']) {
                'paid' => $query->whereHas('invoices', fn (Builder $invoice) => $ofPeriod($invoice)->where('status', 'paid')),
                // A Rp0 bill (free package) is nothing to chase.
                'unpaid' => $query->whereHas('invoices', fn (Builder $invoice) => $ofPeriod($invoice)->where('status', '!=', 'paid')->where('amount', '>', 0)),
                'unbilled' => $query->whereDoesntHave('invoices', $ofPeriod),
            };
        }

        $this->applyJoinedMonth($query, $filters['joined']);

        $query
            ->when($filters['status'], fn (Builder $query, string $status) => $query->where('status', $status))
            ->when($filters['search'], function (Builder $query, string $search): void {
                $pattern = $this->likePattern($search);

                $query->where(fn (Builder $query) => $query
                    ->where('name', 'like', $pattern)
                    ->orWhere('phone', 'like', $pattern)
                    ->orWhere('address', 'like', $pattern)
                    ->orWhere('village', 'like', $pattern));
            });
    }

    /**
     * A "YYYY-MM" join month from the query string, or null.
     */
    private function joinedParam(mixed $value): ?string
    {
        return is_string($value) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $value) === 1 ? $value : null;
    }

    /**
     * Narrow clients to the ones installed in a "YYYY-MM" month.
     *
     * @param  Builder<Client>  $query
     */
    private function applyJoinedMonth(Builder $query, ?string $joined): void
    {
        if ($joined === null) {
            return;
        }

        $start = Carbon::createFromFormat('!Y-m', $joined)->startOfMonth();

        // "Before the next month" keeps the last day even when a time is stored.
        $query->where('joined_at', '>=', $start->toDateString())
            ->where('joined_at', '<', $start->copy()->addMonthNoOverflow()->toDateString());
    }

    /**
     * Months clients were installed in, newest first, for the join filter.
     *
     * @param  Builder<Client>  $query
     * @return list<string>
     */
    private function joinedOptions(Builder $query): array
    {
        return $query->whereNotNull('joined_at')
            ->pluck('joined_at')
            ->map(fn ($date): string => Carbon::parse($date)->format('Y-m'))
            ->unique()
            ->sortDesc()
            ->values()
            ->all();
    }

    /**
     * @return array{0: int, 1: int} Year and month of a "YYYY-MM" period.
     */
    private function periodParts(string $period): array
    {
        [$year, $month] = array_map('intval', explode('-', $period));

        return [$year, $month];
    }

    /**
     * Billing periods to pick from, newest first: every month since the
     * first client was installed, plus months already billed in advance.
     *
     * @return list<string>
     */
    private function periodOptions(?Sales $sales): array
    {
        if (! $sales) {
            return [];
        }

        // From the month the first client was installed up to this month,
        // plus any later month already billed (paid in advance).
        $firstJoined = Client::query()->where('sales_id', $sales->id)->min('joined_at');
        $months = [];

        if ($firstJoined) {
            $cursor = Carbon::parse($firstJoined)->startOfMonth();
            $now = Carbon::now()->startOfMonth();

            while ($cursor->lte($now)) {
                $months[] = $cursor->format('Y-m');
                $cursor = $cursor->addMonthNoOverflow();
            }
        }

        return Invoice::query()
            ->whereHas('client', fn (Builder $client) => $client->where('sales_id', $sales->id))
            ->select(['period_year', 'period_month'])
            ->distinct()
            ->get()
            ->toBase()
            ->map(fn (Invoice $invoice): string => sprintf('%04d-%02d', $invoice->period_year, $invoice->period_month))
            ->merge($months)
            ->push(Carbon::now()->format('Y-m'))
            ->unique()
            ->sortDesc()
            ->values()
            ->all();
    }

    /**
     * @param  Builder<Client>  $query
     * @param  'asc'|'desc'  $direction
     */
    private function applySort(Builder $query, string $sort, string $direction): void
    {
        match ($sort) {
            'package' => $query->orderBy(Package::query()->select('name')->whereColumn('packages.id', 'clients.package_id'), $direction),
            default => $query->orderBy($sort, $direction),
        };

        $query->orderBy('clients.id', $direction);
    }

    /**
     * The sales' client totals, independent of the table filters.
     *
     * @param  Builder<Client>  $scopedQuery  Already limited to this sales' clients.
     * @return array{total: int, active: int, inactive: int}
     */
    private function stats(Builder $scopedQuery): array
    {
        $row = $scopedQuery
            ->toBase()
            ->selectRaw('count(*) as total')
            ->selectRaw('coalesce(sum(case when status = ? then 1 else 0 end), 0) as active', [Client::STATUS_ACTIVE])
            ->first();

        return [
            'total' => (int) $row->total,
            'active' => (int) $row->active,
            'inactive' => (int) $row->total - (int) $row->active,
        ];
    }

    public function store(StoreSalesClientRequest $request): RedirectResponse
    {
        $sales = $this->ownSales($request);

        $data = $request->safe()->except('fotos');
        $data['sales_id'] = $sales->id;
        // Not billed until the PSB work order is completed (see WorkOrderController).
        $data['status'] = Client::STATUS_PENDING_INSTALLATION;

        $client = Client::create($data);
        $this->uploadFotos($request, $client);

        User::query()
            ->withPermission('clients.update')
            ->each(fn (User $admin) => $admin->notify(new NewClientRegistered($client)));

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Client berhasil ditambahkan.']);

        return back(fallback: route('sales.clients.index'));
    }

    public function update(UpdateSalesClientRequest $request, Client $client): RedirectResponse
    {
        $this->authorizeOwnership($request, $client);

        $client->update($request->safe()->except('fotos'));
        $this->uploadFotos($request, $client);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Client berhasil diperbarui.']);

        return back(fallback: route('sales.clients.index'));
    }

    public function destroyPhoto(Request $request, Client $client, ClientPhoto $photo): RedirectResponse
    {
        $this->authorizeOwnership($request, $client);

        abort_if($photo->client_id !== $client->id, 404);

        $this->photos->delete($photo);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Foto berhasil dihapus.']);

        return back();
    }

    private function uploadFotos(Request $request, Client $client): void
    {
        $this->photos->upload($client, $request->file('fotos', []));
    }

    private function ownSales(Request $request): Sales
    {
        $sales = $request->user()->sales;

        abort_if(! $sales, 403, 'Akun Anda tidak terhubung ke profil sales manapun.');

        return $sales;
    }

    private function authorizeOwnership(Request $request, Client $client): void
    {
        abort_if($client->sales_id !== $this->ownSales($request)->id, 403);
    }
}
