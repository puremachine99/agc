<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ReadsTableQuery;
use App\Http\Requests\StoreClientRequest;
use App\Http\Requests\UpdateClientRequest;
use App\Models\BandwidthSource;
use App\Models\Client;
use App\Models\ClientPhoto;
use App\Models\Odp;
use App\Models\Package;
use App\Models\Sales;
use App\Models\User;
use App\Services\ClientDeletionService;
use App\Services\ClientImportService;
use App\Services\ClientOdpPortService;
use App\Services\ClientPhotoService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class ClientController extends Controller
{
    use ReadsTableQuery;

    public function __construct(
        private readonly ClientOdpPortService $odpPorts,
        private readonly ClientPhotoService $photos,
    ) {}

    private const STATUSES = ['pending_installation', 'active', 'inactive', 'suspended'];

    private const SORTS = ['id', 'name', 'package', 'sales', 'collector', 'router_ip', 'modem_sn', 'status', 'joined_at'];

    private const COLUMNS = [
        'id', 'sales_id', 'collector_list_id', 'package_id', 'odp_id', 'name', 'phone',
        'address', 'village', 'district', 'city', 'province', 'latitude', 'longitude',
        'router_ip', 'modem_sn', 'status', 'billing_due_day', 'joined_at', 'deleted_at',
    ];

    /**
     * Client columns to load; the bandwidth source is only there once its migration has run.
     *
     * @return list<string>
     */
    private function columns(): array
    {
        return $this->hasBandwidthSourceColumn()
            ? [...self::COLUMNS, 'bandwidth_source_id']
            : self::COLUMNS;
    }

    private function hasBandwidthSourceColumn(): bool
    {
        return Schema::hasColumn('clients', 'bandwidth_source_id') && Schema::hasTable('bandwidth_sources');
    }

    /**
     * One page of clients, searched, filtered and sorted in the database.
     * Only what a row and the edit form need is loaded; the payment history,
     * work orders and photos of a client are fetched when its detail opens
     * (see {@see show()}).
     */
    public function index(Request $request): Response
    {
        $filters = $this->filters($request);

        $query = Client::query()->with($this->listRelations());
        $this->applyFilters($query, $filters);
        $this->applySort($query, $filters['sort'], $filters['direction']);

        $clients = $query->paginate($filters['per_page'], $this->columns())->withQueryString();

        return Inertia::render('clients/Index', [
            'clients' => $clients,
            'filters' => $filters,
            'joinedOptions' => fn () => $this->joinedOptions(Client::query()),
            'stats' => $this->stats(),
            'trashedCount' => fn () => Client::onlyTrashed()->count(),
            'networkConflicts' => $this->networkConflicts($clients->getCollection()),
            // A client opened for editing through a "?edit=ID" link, even when it is not on this page.
            'editClient' => fn () => ctype_digit((string) $request->query('edit'))
                ? Client::query()->with($this->listRelations())->find((int) $request->query('edit'), $this->columns())
                : null,
            'bandwidthSourceOptions' => $this->hasBandwidthSourceColumn()
                ? BandwidthSource::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'ip_prefix'])
                : [],
            'salesOptions' => Sales::query()->where('status', 'active')->orderBy('name')->get(['id', 'parent_sales_id', 'name']),
            'packageOptions' => Package::query()
                ->with('sales:id')
                ->where('is_active', true)
                ->orderBy('name')
                ->get(['id', 'name', 'speed_mbps', 'price'])
                ->map(fn (Package $package): array => [
                    ...$package->only(['id', 'name', 'speed_mbps', 'price']),
                    'sales_ids' => $package->sales->modelKeys(),
                ]),
            'odpOptions' => Odp::query()
                ->with([
                    'odc:id,olt_id,code,name',
                    'odc.olt:id,code,name',
                    'ports:id,odp_id,port_number,client_id',
                ])
                ->withCount('clients')
                ->orderBy('name')
                ->get(['id', 'odc_id', 'code', 'name', 'capacity_ports']),
            'importColumns' => collect(ClientImportService::COLUMNS)
                ->map(fn (array $column, string $key): array => [
                    'key' => $key,
                    'header' => $column['header'],
                    'required' => $column['required'],
                    'description' => $column['description'],
                ])
                ->values(),
        ]);
    }

    /**
     * The history of one client for the detail dialog: photos, invoices with
     * their payments, and work orders. Loaded on demand so the list stays small.
     */
    public function show(Client $client): JsonResponse
    {
        $client->load([
            'photos:id,client_id,foto_link',
            'invoices' => fn ($query) => $query
                ->orderByDesc('period_year')
                ->orderByDesc('period_month')
                ->with([
                    'payments:id,invoice_id,collector_id,method,amount,paid_at',
                    'payments.collector:id,name',
                ]),
            'workOrders' => fn ($query) => $query
                ->orderByDesc('created_at')
                ->with('teknisi:id,name')
                ->select(['id', 'client_id', 'teknisi_id', 'type', 'status', 'scheduled_at', 'completed_at', 'notes', 'created_at']),
        ]);

        return response()->json([
            'photos' => $client->photos,
            'invoices' => $client->invoices,
            'work_orders' => $client->workOrders,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function listRelations(): array
    {
        return [
            'sales:id,name',
            'collectorList:id,name,collector_id',
            'collectorList.collector:id,name',
            'package:id,name,speed_mbps,price',
            'odp:id,odc_id,code,name',
            'odp.odc:id,olt_id,code,name',
            'odp.odc.olt:id,code,name',
            'odpPort:id,odp_id,client_id,port_number,cable_used_m,cable_loss_db,final_power_db,splice_notes',
        ];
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
     * @return array{search: string|null, status: string|null, sales_id: int|null, trashed: '1'|null, sort: string, direction: 'asc'|'desc', per_page: int}
     */
    private function filters(Request $request): array
    {
        [$sort, $direction] = $this->sorting($request, self::SORTS, 'name', 'asc');

        $status = $request->query('status');
        $salesId = $request->query('sales_id');

        return [
            'search' => $this->searchTerm($request),
            'status' => in_array($status, self::STATUSES, true) ? $status : null,
            'sales_id' => is_string($salesId) && ctype_digit($salesId) ? (int) $salesId : null,
            'joined' => $this->joinedParam($request->query('joined')),
            'trashed' => $request->query('trashed') === '1' ? '1' : null,
            'sort' => $sort,
            'direction' => $direction,
            'per_page' => $this->perPage($request),
        ];
    }

    /**
     * @param  Builder<Client>  $query
     * @param  array{search: string|null, status: string|null, sales_id: int|null, trashed: '1'|null}  $filters
     */
    private function applyFilters(Builder $query, array $filters): void
    {
        $this->applyJoinedMonth($query, $filters['joined']);

        $query
            ->when($filters['trashed'] !== null, fn (Builder $query) => $query->onlyTrashed())
            // Suspended clients only show when that status is picked (or in
            // the trash), so they don't sit next to an active client of the
            // same name.
            ->when(
                $filters['status'],
                fn (Builder $query, string $status) => $query->where('status', $status),
                fn (Builder $query) => $query->when($filters['trashed'] === null, fn (Builder $query) => $query->where('status', '!=', Client::STATUS_SUSPENDED)),
            )
            ->when($filters['sales_id'], fn (Builder $query, int $salesId) => $query->where('sales_id', $salesId))
            ->when($filters['search'], function (Builder $query, string $search): void {
                $pattern = $this->likePattern($search);

                $query->where(function (Builder $query) use ($search, $pattern): void {
                    $query->where('name', 'like', $pattern)
                        ->orWhere('phone', 'like', $pattern)
                        ->orWhere('router_ip', 'like', $pattern)
                        ->orWhere('modem_sn', 'like', $pattern)
                        ->orWhere('address', 'like', $pattern)
                        ->orWhere('village', 'like', $pattern)
                        ->orWhereHas('sales', fn (Builder $sales) => $sales->where('name', 'like', $pattern));

                    if (ctype_digit($search)) {
                        $query->orWhere('id', (int) $search);
                    }
                });
            });
    }

    /**
     * @param  Builder<Client>  $query
     * @param  'asc'|'desc'  $direction
     */
    private function applySort(Builder $query, string $sort, string $direction): void
    {
        match ($sort) {
            'package' => $query->orderBy(Package::query()->select('name')->whereColumn('packages.id', 'clients.package_id'), $direction),
            'sales' => $query->orderBy(Sales::query()->select('name')->whereColumn('sales.id', 'clients.sales_id'), $direction),
            'collector' => $query->orderBy(
                User::query()->select('users.name')
                    ->join('collector_lists', 'collector_lists.collector_id', '=', 'users.id')
                    ->whereColumn('collector_lists.id', 'clients.collector_list_id'),
                $direction,
            ),
            default => $query->orderBy($sort, $direction),
        };

        $query->orderBy('clients.id', $direction);
    }

    /**
     * Client totals, independent of the table filters.
     *
     * @return array{total: int, active: int, inactive: int}
     */
    private function stats(): array
    {
        $row = Client::query()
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

    public function store(StoreClientRequest $request): RedirectResponse
    {
        $client = Client::create($request->safe()->except(['port_number', 'cable_used_m', 'fotos']));
        $this->photos->upload($client, $request->file('fotos', []));

        $this->odpPorts->sync(
            $client,
            $request->validated('odp_id'),
            $request->validated('port_number'),
            $request->validated('cable_used_m'),
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Client berhasil ditambahkan.']);

        return back(fallback: route('clients.index'));
    }

    public function update(UpdateClientRequest $request, Client $client): RedirectResponse
    {
        $client->update($request->safe()->except(['port_number', 'cable_used_m', 'fotos']));
        $this->photos->upload($client, $request->file('fotos', []));

        $this->odpPorts->sync(
            $client,
            $request->validated('odp_id'),
            $request->validated('port_number'),
            $request->validated('cable_used_m'),
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Client berhasil diperbarui.']);

        return back(fallback: route('clients.index'));
    }

    /**
     * Move a client to the trash; it can be restored from there.
     */
    public function destroy(Client $client, ClientDeletionService $deletion): RedirectResponse
    {
        $deletion->trash($client);

        Inertia::flash('toast', ['type' => 'success', 'message' => "Client {$client->name} dipindah ke sampah."]);

        return back(fallback: route('clients.index'));
    }

    public function restore(Client $client, ClientDeletionService $deletion): RedirectResponse
    {
        $deletion->restore($client);

        Inertia::flash('toast', ['type' => 'success', 'message' => "Client {$client->name} dipulihkan."]);

        return back(fallback: route('clients.index'));
    }

    /**
     * Remove a trashed client for good (a client entered by mistake).
     */
    public function forceDestroy(Client $client, ClientDeletionService $deletion): RedirectResponse
    {
        $deletion->forceDelete($client);

        Inertia::flash('toast', ['type' => 'success', 'message' => "Client {$client->name} dihapus permanen."]);

        return back(fallback: route('clients.index'));
    }

    public function destroyPhoto(Client $client, ClientPhoto $photo): RedirectResponse
    {
        abort_if($photo->client_id !== $client->id, 404);

        $this->photos->delete($photo);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Foto berhasil dihapus.']);

        return back(fallback: route('clients.index'));
    }

    /**
     * Active clients sharing an IP router or SN modem with another active
     * client — two live connections can't use the same IP or modem, so these
     * rows are flagged in red until one of them is fixed.
     *
     * Only the clients on this page are checked, but against every active
     * client, so a clash with a client on another page is still flagged.
     *
     * @param  Collection<int, Client>  $pageClients
     * @return array<int, list<string>> client id => warning messages
     */
    private function networkConflicts(Collection $pageClients): array
    {
        $normalized = fn (string $field) => $pageClients
            ->where('status', Client::STATUS_ACTIVE)
            ->filter(fn (Client $client): bool => filled($client->{$field}))
            ->map(fn (Client $client): string => Str::lower(trim($client->{$field})))
            ->unique()
            ->values();

        $ips = $normalized('router_ip');
        $serials = $normalized('modem_sn');

        if ($ips->isEmpty() && $serials->isEmpty()) {
            return [];
        }

        // Every active client sharing one of this page's values, the page's own rows included.
        $activeClients = Client::query()
            ->where('status', Client::STATUS_ACTIVE)
            ->where(function (Builder $query) use ($ips, $serials): void {
                $query
                    ->when($ips->isNotEmpty(), fn (Builder $query) => $query->whereIn(DB::raw('lower(trim(router_ip))'), $ips))
                    ->when($serials->isNotEmpty(), fn (Builder $query) => $query->orWhereIn(DB::raw('lower(trim(modem_sn))'), $serials));
            })
            ->get(['id', 'name', 'router_ip', 'modem_sn', 'status']);

        $conflicts = [];

        foreach (['router_ip' => 'IP router', 'modem_sn' => 'SN modem'] as $field => $label) {
            $activeClients
                ->filter(fn (Client $client): bool => filled($client->{$field}))
                ->groupBy(fn (Client $client): string => Str::lower(trim($client->{$field})))
                ->filter(fn (Collection $group): bool => $group->count() > 1)
                ->each(function (Collection $group) use ($field, $label, &$conflicts): void {
                    foreach ($group as $client) {
                        $others = $group->reject(fn (Client $other): bool => $other->is($client))->pluck('name')->join(', ');
                        $conflicts[$client->id][] = "{$label} {$client->{$field}} sama dengan {$others}";
                    }
                });
        }

        return array_intersect_key($conflicts, array_flip($pageClients->modelKeys()));
    }
}
