<?php

namespace App\Http\Controllers\Teknisi;

use App\Http\Controllers\Controller;
use App\Http\Requests\Teknisi\StoreWorkOrderRequest;
use App\Http\Requests\Teknisi\UpdateWorkOrderRequest;
use App\Models\Client;
use App\Models\DamageItem;
use App\Models\Expense;
use App\Models\Odp;
use App\Models\OdpPort;
use App\Models\Package;
use App\Models\Sales;
use App\Models\Teknisi;
use App\Models\WorkOrder;
use App\Models\WorkOrderDetail;
use App\Models\User;
use App\Notifications\WorkOrderAssigned;
use App\Notifications\WorkOrderAwaitingApproval;
use App\Notifications\WorkOrderReviewed;
use App\Services\PonCascadeService;
use App\Services\PonDiagramService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class WorkOrderController extends Controller
{
    public function __construct(private readonly PonCascadeService $ponCascade) {}

    public function index(Request $request): Response
    {
        $seesAllWorkOrders = $request->user()->can('work_orders.view_all');
        $teknisi = $seesAllWorkOrders ? null : $request->user()->teknisi;

        $workOrders = WorkOrder::query()
            ->unless($seesAllWorkOrders, fn ($query) => $teknisi
                ? $query->assignedTo($teknisi)
                // A teknisi account not yet linked to a profile sees nothing.
                : $query->whereRaw('1 = 0'))
            ->with([
                'client:id,name,phone,address,district,city,latitude,longitude,package_id,status,modem_sn,house_photo_path',
                'client.package:id,name,speed_mbps',
                'teknisi:id,name,type,employment',
                'partnerTeknisi:id,name,type,employment',
                'detail',
                'detail.odp:id,odc_id,code,name',
                'detail.odp.odc:id,olt_id,code,name',
                'detail.odp.odc.olt:id,code,name',
                'items:id,work_order_id,damage_item_id,description,cost',
            ])
            ->orderByDesc('scheduled_at')
            ->get()
            ->each(fn (WorkOrder $workOrder) => $workOrder->client?->setAttribute('has_house_photo', $workOrder->client->house_photo_path !== null));

        return Inertia::render('teknisi/WorkOrders', [
            'workOrders' => $workOrders,
            // Admin picks any client; a teknisi only needs the clients of their own jobs.
            'clients' => Client::query()
                ->unless($seesAllWorkOrders, fn ($query) => $query->whereIn('id', $workOrders->pluck('client_id')->filter()))
                ->orderBy('name')
                ->get(['id', 'name', 'odp_id', 'status']),
            // For adding a prospective (PSB) client from this page.
            'salesOptions' => $request->user()->can('work_orders.create')
                ? Sales::query()->where('status', 'active')->orderBy('name')->get(['id', 'name'])
                : [],
            'packageOptions' => Package::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'damageItemOptions' => DamageItem::query()->where('is_active', true)->orderBy('category')->orderBy('name')->get(['id', 'name', 'category', 'requires_modem_sn']),
            'teknisiOptions' => Teknisi::query()->orderBy('name')->get(['id', 'name', 'type', 'employment']),
            'odpOptions' => Odp::query()
                ->with([
                    'odc:id,olt_id,code,name',
                    'odc.olt:id,code,name',
                    'ports:id,odp_id,port_number,client_id',
                ])
                ->orderBy('name')
                ->get(['id', 'odc_id', 'code', 'name', 'capacity_ports']),
        ]);
    }

    public function store(StoreWorkOrderRequest $request): RedirectResponse
    {
        $data = $request->safe()->except(['odp_id', 'port_number', 'router_ip', 'modem_sn', 'power_redaman', 'cable_used_m', 'foto', 'items']);
        $data['status'] = $this->statusAfterSubmit($request, $data['status'], null);
        $data['completed_at'] = $data['status'] === 'completed' ? now() : null;

        $workOrder = WorkOrder::create($data);

        $this->syncDetail($request, $workOrder);
        $this->syncItemsAndCost($request, $workOrder);

        if ($workOrder->status === 'completed') {
            $this->bookWorkOrderExpenses($workOrder, $request);
        }

        collect([$workOrder->teknisi, $workOrder->partnerTeknisi])
            ->filter()
            ->each(fn (Teknisi $teknisi) => $teknisi->user?->notify(new WorkOrderAssigned($workOrder)));

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Work order berhasil ditambahkan.']);

        return to_route('teknisi.work-orders.index');
    }

    public function update(UpdateWorkOrderRequest $request, WorkOrder $workOrder): RedirectResponse
    {
        $teknisi = $this->ownTeknisi($request);
        abort_if($teknisi && ! $workOrder->isAssignedTo($teknisi), 403);

        $data = $request->safe()->except(['odp_id', 'port_number', 'router_ip', 'modem_sn', 'power_redaman', 'cable_used_m', 'foto', 'items', 'package_id']);
        $previousStatus = $workOrder->status;

        if (in_array($data['status'], ['completed', 'awaiting_approval'], true)) {
            $this->assertSwappedModemHasNewSn($request, $workOrder);
            $this->assertInstalledClientIsFilledIn($request, $workOrder);
        }
        $data['status'] = $this->statusAfterSubmit($request, $data['status'], $previousStatus);
        $data['completed_at'] = $data['status'] === 'completed'
            ? ($workOrder->completed_at ?? now())
            : null;

        $workOrder->update($data);

        $this->syncPsbClientPackage($request, $workOrder);
        $this->syncDetail($request, $workOrder);
        $this->syncItemsAndCost($request, $workOrder);
        $this->activateInstalledClient($workOrder);

        if ($data['status'] === 'completed' && $previousStatus !== 'completed') {
            $this->bookWorkOrderExpenses($workOrder, $request);
        }

        if ($data['status'] === 'awaiting_approval' && $previousStatus !== 'awaiting_approval') {
            User::query()
                ->withPermission('work_orders.approve')
                ->whereKeyNot($request->user()->id)
                ->each(fn (User $user) => $user->notify(new WorkOrderAwaitingApproval($workOrder)));
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => $data['status'] === 'awaiting_approval'
            ? 'Work order dikirim ke admin, menunggu ACC clear.'
            : 'Work order berhasil diperbarui.']);

        return to_route('teknisi.work-orders.index');
    }

    /**
     * The office checked the job and accepts it as clear: it is closed, and a
     * finished installation activates the client exactly as before.
     */
    public function approve(Request $request, WorkOrder $workOrder): RedirectResponse
    {
        $this->assertAwaitingApproval($workOrder);

        $workOrder->update([
            'status' => 'completed',
            'completed_at' => $workOrder->completed_at ?? now(),
            'reviewed_by' => $request->user()->id,
            'reviewed_at' => now(),
            'review_note' => null,
        ]);

        if ($workOrder->detail && $workOrder->client_id) {
            $this->syncClientFromDetail($workOrder, $workOrder->detail);
        }

        $this->activateInstalledClient($workOrder);
        $this->bookWorkOrderExpenses($workOrder, $request);
        $this->notifyTeknisi($workOrder);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Work order di-ACC clear.']);

        return back();
    }

    /**
     * Not clear yet: the job goes back to the teknisi with what is missing.
     */
    public function reject(Request $request, WorkOrder $workOrder): RedirectResponse
    {
        $note = $request->validate(
            ['review_note' => ['required', 'string', 'max:1000']],
            ['review_note.required' => 'Tulis apa yang belum clear.'],
        )['review_note'];

        $this->assertAwaitingApproval($workOrder);

        $workOrder->update([
            'status' => 'in_progress',
            'reviewed_by' => $request->user()->id,
            'reviewed_at' => now(),
            'review_note' => $note,
        ]);

        $this->notifyTeknisi($workOrder);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Work order dikembalikan ke teknisi.']);

        return back();
    }

    /**
     * Only whoever may approve closes a job; anyone else marking it done
     * sends it for approval. A job already closed stays closed.
     */
    private function statusAfterSubmit(Request $request, string $status, ?string $previousStatus): string
    {
        if ($status !== 'completed' || $previousStatus === 'completed' || $request->user()->can('work_orders.approve')) {
            return $status;
        }

        return 'awaiting_approval';
    }

    /**
     * A teknisi finishing an installation (PSB) must have filled in what
     * makes the client billable: the package and the router IP. Everything
     * else about the new client stays optional. The office is not held to it.
     */
    private function assertInstalledClientIsFilledIn(UpdateWorkOrderRequest $request, WorkOrder $workOrder): void
    {
        if ($request->validated('type') !== 'psb' || $request->user()->can('work_orders.assign')) {
            return;
        }

        $errors = [];

        if (blank($request->validated('package_id')) && blank($workOrder->client?->package_id)) {
            $errors['package_id'] = 'Pilih paket client sebelum menyelesaikan pemasangan.';
        }

        if (blank($request->validated('router_ip')) && blank($workOrder->detail?->router_ip) && blank($workOrder->client?->router_ip)) {
            $errors['router_ip'] = 'Isi IP router sebelum menyelesaikan pemasangan.';
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * The package the teknisi picked for the client being installed.
     */
    private function syncPsbClientPackage(UpdateWorkOrderRequest $request, WorkOrder $workOrder): void
    {
        if ($workOrder->type !== 'psb' || ! $workOrder->client_id || blank($request->validated('package_id'))) {
            return;
        }

        $workOrder->client()->update(['package_id' => $request->validated('package_id')]);
    }

    /**
     * A job with a modem swap can't be finished without the new modem's
     * serial number, and it must not be the one the client already has.
     */
    private function assertSwappedModemHasNewSn(UpdateWorkOrderRequest $request, WorkOrder $workOrder): void
    {
        $swapsModem = DamageItem::query()
            ->whereIn('id', collect($request->validated('items', []))->pluck('damage_item_id'))
            ->where('requires_modem_sn', true)
            ->exists();

        if (! $swapsModem) {
            return;
        }

        $newSn = trim((string) $request->validated('modem_sn'));

        if ($newSn === '') {
            throw ValidationException::withMessages(['modem_sn' => 'Ganti modem: isi SN modem baru sebelum menyelesaikan pekerjaan.']);
        }

        if ($workOrder->client && strcasecmp($newSn, (string) $workOrder->client->modem_sn) === 0) {
            throw ValidationException::withMessages(['modem_sn' => 'SN modem baru masih sama dengan SN modem lama client.']);
        }
    }

    /**
     * A closed job's costs go to Finance, once per job: its priced options
     * (a new modem, a lent router) as the client's expenses at today's
     * price, and the labour (freelance fee or overtime) under wages.
     */
    private function bookWorkOrderExpenses(WorkOrder $workOrder, Request $request): void
    {
        if (Expense::query()->where('work_order_id', $workOrder->id)->exists()) {
            return;
        }

        $workOrder->loadMissing('items.damageItem', 'teknisi');

        if ((float) $workOrder->labor_cost > 0) {
            $isFreelance = $workOrder->teknisi?->employment === 'freelance';

            Expense::create([
                'spent_at' => now()->toDateString(),
                'category' => 'gaji',
                'client_id' => $workOrder->client_id,
                'work_order_id' => $workOrder->id,
                'amount' => $workOrder->labor_cost,
                'description' => ($isFreelance ? 'Upah freelance ' : 'Lembur ')
                    .($workOrder->teknisi?->name ?? 'teknisi')." (WO #{$workOrder->id})",
                'created_by' => $request->user()->id,
            ]);
        }

        foreach ($workOrder->items as $item) {
            $option = $item->damageItem;

            if (! $option?->expense_category || (float) $option->cost <= 0) {
                continue;
            }

            Expense::create([
                'spent_at' => now()->toDateString(),
                'category' => $option->expense_category,
                'client_id' => $workOrder->client_id,
                'work_order_id' => $workOrder->id,
                'amount' => $option->cost,
                'description' => "{$option->name} (WO #{$workOrder->id})",
                'created_by' => $request->user()->id,
            ]);
        }
    }

    private function assertAwaitingApproval(WorkOrder $workOrder): void
    {
        if ($workOrder->status !== 'awaiting_approval') {
            throw ValidationException::withMessages(['status' => 'Work order ini tidak sedang menunggu ACC.']);
        }
    }

    private function notifyTeknisi(WorkOrder $workOrder): void
    {
        collect([$workOrder->teknisi, $workOrder->partnerTeknisi])
            ->filter()
            ->unique('id')
            ->each(fn (Teknisi $teknisi) => $teknisi->user?->notify(new WorkOrderReviewed($workOrder)));
    }

    /**
     * The client's PON as a small tree (OLT, PON, ODC, ODP, every client),
     * fetched when a maintenance job is opened. Only for whoever sees every
     * job or the teknisi on this one.
     */
    public function ponDiagram(Request $request, WorkOrder $workOrder, PonDiagramService $diagrams): JsonResponse
    {
        $teknisi = $this->ownTeknisi($request);
        abort_if($teknisi && ! $workOrder->isAssignedTo($teknisi), 403);

        return response()->json([
            'diagram' => $workOrder->client ? $diagrams->forClient($workOrder->client) : null,
        ]);
    }

    public function destroy(WorkOrder $workOrder): RedirectResponse
    {
        $workOrder->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Work order berhasil dihapus.']);

        return to_route('teknisi.work-orders.index');
    }

    private function syncItemsAndCost(StoreWorkOrderRequest|UpdateWorkOrderRequest $request, WorkOrder $workOrder): void
    {
        $workOrder->items()->delete();

        // Only maintenance takes the (predicted / repaired) damage items.
        if ($workOrder->type === 'maintenance') {
            $damageItems = DamageItem::query()
                ->whereIn('id', collect($request->validated('items', []))->pluck('damage_item_id'))
                ->get()
                ->keyBy('id');

            $workOrder->items()->createMany(
                collect($request->validated('items', []))
                    ->filter(fn (array $item) => $damageItems->has($item['damage_item_id']))
                    ->map(fn (array $item) => [
                        'damage_item_id' => $item['damage_item_id'],
                        'description' => $damageItems[$item['damage_item_id']]->name,
                        // The option's price is a material cost booked to Finance on close, not the teknisi's fee.
                        'cost' => 0,
                    ])
                    ->all(),
            );
        }

        $workOrder->update(['total_cost' => $workOrder->refresh()->calculateTotalCost()]);
    }

    private function syncDetail(StoreWorkOrderRequest|UpdateWorkOrderRequest $request, WorkOrder $workOrder): void
    {
        $detail = array_filter([
            'odp_id' => $request->validated('odp_id'),
            'port_number' => $request->validated('port_number'),
            'router_ip' => $request->validated('router_ip'),
            'modem_sn' => $request->validated('modem_sn'),
            'power_redaman' => $request->validated('power_redaman'),
            'cable_used_m' => $request->validated('cable_used_m'),
        ], fn ($value) => $value !== null);

        if ($request->hasFile('foto')) {
            $path = Storage::disk('google')->putFile('work-orders', $request->file('foto'));
            $detail['foto_link'] = Storage::disk('google')->url($path);
        }

        if (empty($detail) && ! $workOrder->detail) {
            return;
        }

        // Remember the client's modem before a swap, once, for the record.
        $clientModemSn = $workOrder->client?->modem_sn;

        if (isset($detail['modem_sn']) && $clientModemSn && $clientModemSn !== $detail['modem_sn'] && ! $workOrder->detail?->previous_modem_sn) {
            $detail['previous_modem_sn'] = $clientModemSn;
        }

        $savedDetail = $workOrder->detail()->updateOrCreate(['work_order_id' => $workOrder->id], $detail);

        if ($workOrder->status === 'completed' && $workOrder->client_id) {
            $this->syncClientFromDetail($workOrder, $savedDetail);
        }
    }

    /**
     * A completed installation (PSB) is what turns a sales lead into a
     * billable client.
     */
    private function activateInstalledClient(WorkOrder $workOrder): void
    {
        if ($workOrder->status !== 'completed' || $workOrder->type !== 'psb' || ! $workOrder->client_id) {
            return;
        }

        $workOrder->client()
            ->where('status', Client::STATUS_PENDING_INSTALLATION)
            ->update(['status' => Client::STATUS_ACTIVE]);
    }

    private function syncClientFromDetail(WorkOrder $workOrder, WorkOrderDetail $detail): void
    {
        $updates = array_filter([
            'odp_id' => $detail->odp_id,
            'router_ip' => $detail->router_ip,
            'modem_sn' => $detail->modem_sn,
        ], fn ($value) => $value !== null);

        if ($updates !== []) {
            $workOrder->client()->update($updates);
        }

        if ($detail->odp_id && $detail->port_number) {
            $this->syncOdpPort($workOrder, $detail);
        }
    }

    private function syncOdpPort(WorkOrder $workOrder, WorkOrderDetail $detail): void
    {
        $odp = Odp::find($detail->odp_id);

        if (! $odp) {
            return;
        }

        $port = OdpPort::firstOrNew(['client_id' => $workOrder->client_id]);

        $port->fill([
            'odp_id' => $odp->id,
            'port_number' => $detail->port_number,
            'client_id' => $workOrder->client_id,
        ]);

        if (blank($port->label)) {
            $port->label = $workOrder->client->name;
        }

        if ($detail->cable_used_m !== null) {
            $port->cable_brought_m = $detail->cable_used_m;
            $port->cable_remaining_m = 0;
        }

        $port->save();

        $this->ponCascade->recalculatePort($port, $odp);
    }

    /**
     * The teknisi profile whose work orders a non-admin user may see; null
     * only for admins. A teknisi account without a profile is refused, so it
     * can never fall through to the admin's "see everything" view.
     */
    private function ownTeknisi(Request $request): ?Teknisi
    {
        $user = $request->user();

        if ($user->can('work_orders.view_all')) {
            return null;
        }

        abort_if(! $user->teknisi, 403, 'Akun Anda belum terhubung ke profil teknisi. Hubungi admin.');

        return $user->teknisi;
    }
}
