<?php

use App\Models\Client;
use App\Models\DamageItem;
use App\Models\Odp;
use App\Models\OdpPort;
use App\Models\Teknisi;
use App\Models\User;
use App\Models\WorkOrder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

function createWorkOrderClient(): Client
{
    $salesId = DB::table('sales')->insertGetId([
        'user_id' => User::factory()->create()->id,
        'name' => 'Sales Test',
        'status' => 'active',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $packageId = DB::table('packages')->insertGetId([
        'name' => 'Paket Test',
        'price' => 100000,
        'is_active' => true,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    return Client::create([
        'sales_id' => $salesId,
        'package_id' => $packageId,
        'name' => 'Client Test',
        'status' => 'active',
        'joined_at' => now(),
    ]);
}

function createWorkOrderTeknisi(): Teknisi
{
    return Teknisi::create([
        'user_id' => User::factory()->create()->id,
        'name' => 'Teknisi Test',
        'type' => 'maintenance',
    ]);
}

test('guests cannot access work order index', function () {
    $this->get(route('teknisi.work-orders.index'))->assertRedirect(route('login'));
});

test('work order index renders with client and teknisi options', function () {
    $client = createWorkOrderClient();
    createWorkOrderTeknisi();

    WorkOrder::create([
        'client_id' => $client->id,
        'type' => 'psb',
        'status' => 'pending',
    ]);

    $this->actingAs(User::factory()->create())
        ->get(route('teknisi.work-orders.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('teknisi/WorkOrders')
            ->has('workOrders', 1)
            ->has('clients', 1)
            ->has('teknisiOptions', 1),
        );
});

test('a work order can be created without a teknisi assigned', function () {
    $client = createWorkOrderClient();

    $this->actingAs(User::factory()->create())
        ->post(route('teknisi.work-orders.store'), [
            'client_id' => $client->id,
            'teknisi_id' => '',
            'type' => 'psb',
            'status' => 'pending',
        ])
        ->assertRedirect(route('teknisi.work-orders.index'));

    $this->assertDatabaseHas('work_orders', [
        'client_id' => $client->id,
        'teknisi_id' => null,
        'status' => 'pending',
    ]);
});

test('a work order requires a valid client', function () {
    $this->actingAs(User::factory()->create())
        ->post(route('teknisi.work-orders.store'), [
            'client_id' => 9999,
            'type' => 'psb',
            'status' => 'pending',
        ])
        ->assertSessionHasErrors('client_id');
});

test('marking a work order completed stamps completed_at automatically', function () {
    $client = createWorkOrderClient();
    $teknisi = createWorkOrderTeknisi();

    $workOrder = WorkOrder::create([
        'client_id' => $client->id,
        'teknisi_id' => $teknisi->id,
        'type' => 'maintenance',
        'status' => 'pending',
    ]);

    expect($workOrder->completed_at)->toBeNull();

    $this->actingAs(User::factory()->create())
        ->put(route('teknisi.work-orders.update', $workOrder), [
            'client_id' => $client->id,
            'teknisi_id' => $teknisi->id,
            'type' => 'maintenance',
            'status' => 'completed',
        ])
        ->assertRedirect(route('teknisi.work-orders.index'));

    expect($workOrder->fresh()->completed_at)->not->toBeNull();
});

test('a work order can record its odp path and redaman reading', function () {
    $client = createWorkOrderClient();
    $odp = Odp::factory()->create();

    $this->actingAs(User::factory()->create())
        ->post(route('teknisi.work-orders.store'), [
            'client_id' => $client->id,
            'type' => 'psb',
            'status' => 'pending',
            'odp_id' => $odp->id,
            'power_redaman' => -21.5,
        ])
        ->assertRedirect(route('teknisi.work-orders.index'));

    $workOrder = WorkOrder::where('client_id', $client->id)->firstOrFail();

    $this->assertDatabaseHas('work_order_details', [
        'work_order_id' => $workOrder->id,
        'odp_id' => $odp->id,
        'power_redaman' => -21.5,
    ]);
});

test('uploading a work order photo stores it on the google disk and saves the link', function () {
    Storage::fake('google');

    $client = createWorkOrderClient();

    $this->actingAs(User::factory()->create())
        ->post(route('teknisi.work-orders.store'), [
            'client_id' => $client->id,
            'type' => 'maintenance',
            'status' => 'pending',
            'foto' => UploadedFile::fake()->image('instalasi.jpg'),
        ])
        ->assertRedirect(route('teknisi.work-orders.index'));

    $workOrder = WorkOrder::where('client_id', $client->id)->firstOrFail();
    $detail = $workOrder->detail;

    expect($detail)->not->toBeNull();
    expect($detail->foto_link)->not->toBeNull();
});

test('completing a work order syncs the odp and router ip onto its client', function () {
    $client = createWorkOrderClient();
    $odp = Odp::factory()->create();

    $workOrder = WorkOrder::create([
        'client_id' => $client->id,
        'type' => 'psb',
        'status' => 'pending',
    ]);

    $this->actingAs(User::factory()->create())
        ->put(route('teknisi.work-orders.update', $workOrder), [
            'client_id' => $client->id,
            'type' => 'psb',
            'status' => 'completed',
            'odp_id' => $odp->id,
            'router_ip' => '172.20.33.99',
        ])
        ->assertRedirect(route('teknisi.work-orders.index'));

    expect($client->fresh()->odp_id)->toBe($odp->id);
    expect($client->fresh()->router_ip)->toBe('172.20.33.99');
});

test('a work order can record the modem serial number', function () {
    $client = createWorkOrderClient();

    $this->actingAs(User::factory()->create())
        ->post(route('teknisi.work-orders.store'), [
            'client_id' => $client->id,
            'type' => 'psb',
            'status' => 'pending',
            'modem_sn' => 'HWTC12345678',
        ])
        ->assertRedirect(route('teknisi.work-orders.index'));

    $workOrder = WorkOrder::where('client_id', $client->id)->firstOrFail();

    expect($workOrder->detail->modem_sn)->toBe('HWTC12345678');
});

test('completing a work order syncs the modem serial number onto its client', function () {
    $client = createWorkOrderClient();

    $workOrder = WorkOrder::create([
        'client_id' => $client->id,
        'type' => 'psb',
        'status' => 'pending',
    ]);

    $this->actingAs(User::factory()->create())
        ->put(route('teknisi.work-orders.update', $workOrder), [
            'client_id' => $client->id,
            'type' => 'psb',
            'status' => 'completed',
            'modem_sn' => 'HWTC12345678',
        ])
        ->assertRedirect(route('teknisi.work-orders.index'));

    expect($client->fresh()->modem_sn)->toBe('HWTC12345678');
});

test('completing a work order with a port and cable reading creates the odp port entry', function () {
    $client = createWorkOrderClient();
    $odp = Odp::factory()->create(['capacity_ports' => 8]);

    $workOrder = WorkOrder::create([
        'client_id' => $client->id,
        'type' => 'psb',
        'status' => 'pending',
    ]);

    $this->actingAs(User::factory()->create())
        ->put(route('teknisi.work-orders.update', $workOrder), [
            'client_id' => $client->id,
            'type' => 'psb',
            'status' => 'completed',
            'odp_id' => $odp->id,
            'port_number' => 3,
            'cable_used_m' => 45.5,
        ])
        ->assertRedirect(route('teknisi.work-orders.index'));

    $this->assertDatabaseHas('work_order_details', [
        'work_order_id' => $workOrder->id,
        'port_number' => 3,
        'cable_used_m' => 45.5,
    ]);

    $port = OdpPort::where('client_id', $client->id)->first();

    expect($port)->not->toBeNull()
        ->and($port->odp_id)->toBe($odp->id)
        ->and($port->port_number)->toBe(3)
        ->and($port->cable_used_m)->toBe(45.5)
        ->and($port->label)->toBe($client->name);
});

test('moving the same client to a different port on the same odp is allowed', function () {
    $client = createWorkOrderClient();
    $odp = Odp::factory()->create(['capacity_ports' => 8]);

    OdpPort::create([
        'odp_id' => $odp->id,
        'port_number' => 3,
        'client_id' => $client->id,
    ]);

    $workOrder = WorkOrder::create([
        'client_id' => $client->id,
        'type' => 'psb',
        'status' => 'pending',
    ]);

    $this->actingAs(User::factory()->create())
        ->put(route('teknisi.work-orders.update', $workOrder), [
            'client_id' => $client->id,
            'type' => 'psb',
            'status' => 'completed',
            'odp_id' => $odp->id,
            'port_number' => 3,
        ])
        ->assertRedirect(route('teknisi.work-orders.index'));

    expect(OdpPort::where('client_id', $client->id)->count())->toBe(1);
});

test('a work order rejects a port already taken by another client on the same odp', function () {
    $takenByClient = createWorkOrderClient();
    $client = createWorkOrderClient();
    $odp = Odp::factory()->create(['capacity_ports' => 8]);

    OdpPort::create([
        'odp_id' => $odp->id,
        'port_number' => 3,
        'client_id' => $takenByClient->id,
    ]);

    $workOrder = WorkOrder::create([
        'client_id' => $client->id,
        'type' => 'psb',
        'status' => 'pending',
    ]);

    $this->actingAs(User::factory()->create())
        ->put(route('teknisi.work-orders.update', $workOrder), [
            'client_id' => $client->id,
            'type' => 'psb',
            'status' => 'completed',
            'odp_id' => $odp->id,
            'port_number' => 3,
        ])
        ->assertSessionHasErrors('port_number');
});

test('a work order rejects a port number beyond the odp capacity', function () {
    $client = createWorkOrderClient();
    $odp = Odp::factory()->create(['capacity_ports' => 4]);

    $this->actingAs(User::factory()->create())
        ->post(route('teknisi.work-orders.store'), [
            'client_id' => $client->id,
            'type' => 'psb',
            'status' => 'pending',
            'odp_id' => $odp->id,
            'port_number' => 5,
        ])
        ->assertSessionHasErrors('port_number');
});

test('a client is not touched while its work order is still in progress', function () {
    $client = createWorkOrderClient();
    $odp = Odp::factory()->create();

    $workOrder = WorkOrder::create([
        'client_id' => $client->id,
        'type' => 'psb',
        'status' => 'pending',
    ]);

    $this->actingAs(User::factory()->create())
        ->put(route('teknisi.work-orders.update', $workOrder), [
            'client_id' => $client->id,
            'type' => 'psb',
            'status' => 'in_progress',
            'odp_id' => $odp->id,
            'router_ip' => '172.20.33.99',
        ])
        ->assertRedirect(route('teknisi.work-orders.index'));

    expect($client->fresh()->odp_id)->toBeNull();
    expect($client->fresh()->router_ip)->toBeNull();
});

test('a teknisi only sees work orders assigned to them', function () {
    $ownTeknisiUser = User::factory()->create(['roles' => ['teknisi']]);
    $ownTeknisi = Teknisi::create([
        'user_id' => $ownTeknisiUser->id,
        'name' => 'Teknisi Sendiri',
        'type' => 'maintenance',
    ]);
    $otherTeknisi = createWorkOrderTeknisi();
    $client = createWorkOrderClient();

    WorkOrder::create([
        'client_id' => $client->id,
        'teknisi_id' => $ownTeknisi->id,
        'type' => 'maintenance',
        'status' => 'pending',
    ]);
    WorkOrder::create([
        'client_id' => $client->id,
        'teknisi_id' => $otherTeknisi->id,
        'type' => 'maintenance',
        'status' => 'pending',
    ]);

    $this->actingAs($ownTeknisiUser)
        ->get(route('teknisi.work-orders.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('teknisi/WorkOrders')
            ->has('workOrders', 1)
            ->where('workOrders.0.teknisi_id', $ownTeknisi->id),
        );
});

test('a teknisi cannot update a work order assigned to someone else', function () {
    $teknisiUser = User::factory()->create(['roles' => ['teknisi']]);
    Teknisi::create([
        'user_id' => $teknisiUser->id,
        'name' => 'Teknisi Sendiri',
        'type' => 'maintenance',
    ]);
    $otherTeknisi = createWorkOrderTeknisi();
    $client = createWorkOrderClient();

    $workOrder = WorkOrder::create([
        'client_id' => $client->id,
        'teknisi_id' => $otherTeknisi->id,
        'type' => 'maintenance',
        'status' => 'pending',
    ]);

    $this->actingAs($teknisiUser)
        ->put(route('teknisi.work-orders.update', $workOrder), [
            'client_id' => $client->id,
            'teknisi_id' => $otherTeknisi->id,
            'type' => 'maintenance',
            'status' => 'completed',
        ])
        ->assertForbidden();

    expect($workOrder->fresh()->status)->toBe('pending');
});

test('a teknisi can update their own assigned work order', function () {
    $teknisiUser = User::factory()->create(['roles' => ['teknisi']]);
    $teknisi = Teknisi::create([
        'user_id' => $teknisiUser->id,
        'name' => 'Teknisi Sendiri',
        'type' => 'maintenance',
    ]);
    $client = createWorkOrderClient();

    $workOrder = WorkOrder::create([
        'client_id' => $client->id,
        'teknisi_id' => $teknisi->id,
        'type' => 'maintenance',
        'status' => 'pending',
    ]);

    $this->actingAs($teknisiUser)
        ->put(route('teknisi.work-orders.update', $workOrder), [
            'client_id' => $client->id,
            'teknisi_id' => $teknisi->id,
            'type' => 'maintenance',
            'status' => 'in_progress',
        ])
        ->assertRedirect(route('teknisi.work-orders.index'));

    expect($workOrder->fresh()->status)->toBe('in_progress');
});

test('a teknisi cannot change the client, teknisi, or type of their work order', function () {
    $teknisiUser = User::factory()->create(['roles' => ['teknisi']]);
    $teknisi = Teknisi::create([
        'user_id' => $teknisiUser->id,
        'name' => 'Teknisi Sendiri',
        'type' => 'maintenance',
    ]);
    $otherTeknisi = createWorkOrderTeknisi();
    $client = createWorkOrderClient();
    $otherClient = Client::create([
        'sales_id' => $client->sales_id,
        'package_id' => $client->package_id,
        'name' => 'Client Lain',
        'status' => 'active',
        'joined_at' => now(),
    ]);

    $workOrder = WorkOrder::create([
        'client_id' => $client->id,
        'teknisi_id' => $teknisi->id,
        'type' => 'maintenance',
        'status' => 'pending',
    ]);

    $this->actingAs($teknisiUser)
        ->put(route('teknisi.work-orders.update', $workOrder), [
            'client_id' => $otherClient->id,
            'teknisi_id' => $otherTeknisi->id,
            'type' => 'psb',
            'status' => 'in_progress',
        ])
        ->assertRedirect(route('teknisi.work-orders.index'));

    $workOrder->refresh();

    expect($workOrder->client_id)->toBe($client->id)
        ->and($workOrder->teknisi_id)->toBe($teknisi->id)
        ->and($workOrder->type)->toBe('maintenance')
        ->and($workOrder->status)->toBe('in_progress');
});

test('a partner teknisi sees and can update the work order they are paired on', function () {
    $partnerUser = User::factory()->create(['roles' => ['teknisi']]);
    $partner = Teknisi::create([
        'user_id' => $partnerUser->id,
        'name' => 'Teknisi Pendamping',
        'type' => 'psb',
    ]);
    $main = createWorkOrderTeknisi();
    $client = createWorkOrderClient();

    $workOrder = WorkOrder::create([
        'client_id' => $client->id,
        'teknisi_id' => $main->id,
        'partner_teknisi_id' => $partner->id,
        'type' => 'psb',
        'status' => 'pending',
    ]);

    $this->actingAs($partnerUser)
        ->get(route('teknisi.work-orders.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->has('workOrders', 1)
            ->where('workOrders.0.partner_teknisi.name', 'Teknisi Pendamping'),
        );

    $this->actingAs($partnerUser)
        ->put(route('teknisi.work-orders.update', $workOrder), [
            'partner_teknisi_id' => null,
            'status' => 'in_progress',
        ])
        ->assertRedirect(route('teknisi.work-orders.index'));

    expect($workOrder->fresh())
        ->status->toBe('in_progress')
        ->partner_teknisi_id->toBe($partner->id);
});

test('both teknisi of a pair are notified when a work order is created', function () {
    $main = createWorkOrderTeknisi();
    $partner = createWorkOrderTeknisi();
    $client = createWorkOrderClient();

    $this->actingAs(User::factory()->create())
        ->post(route('teknisi.work-orders.store'), [
            'client_id' => $client->id,
            'teknisi_id' => $main->id,
            'partner_teknisi_id' => $partner->id,
            'type' => 'psb',
            'status' => 'pending',
        ])
        ->assertSessionHasNoErrors();

    expect($main->user->notifications()->count())->toBe(1)
        ->and($partner->user->notifications()->count())->toBe(1);
});

test('the main teknisi may also be picked as the partner', function () {
    $main = createWorkOrderTeknisi();
    $client = createWorkOrderClient();

    $this->actingAs(User::factory()->create())
        ->post(route('teknisi.work-orders.store'), [
            'client_id' => $client->id,
            'teknisi_id' => $main->id,
            'partner_teknisi_id' => $main->id,
            'type' => 'psb',
            'status' => 'pending',
        ])
        ->assertSessionHasNoErrors();

    expect(WorkOrder::sole()->partner_teknisi_id)->toBe($main->id);
});

test('field teknisi no longer get the client list, topology or collector menus', function () {
    $permissions = User::factory()->create(['roles' => ['teknisi']])->permissions();

    expect($permissions)->toContain('work_orders.view')
        ->not->toContain('network_clients.view')
        ->not->toContain('network.view')
        ->not->toContain('collector.view');
});

test('a damage item no longer needs a cost', function () {
    $this->actingAs(User::factory()->create())
        ->post(route('damage-items.store'), ['name' => 'Ganti modem', 'is_active' => true])
        ->assertSessionHasNoErrors();

    expect(DamageItem::sole()->cost)->toBe(0.0);
});

test('admin plans the cable length and the teknisi cannot change it', function () {
    $teknisiUser = User::factory()->create(['roles' => ['teknisi']]);
    $teknisi = Teknisi::create(['user_id' => $teknisiUser->id, 'name' => 'Teknisi', 'type' => 'psb']);
    $client = createWorkOrderClient();

    $this->actingAs(User::factory()->create())
        ->post(route('teknisi.work-orders.store'), [
            'client_id' => $client->id,
            'teknisi_id' => $teknisi->id,
            'type' => 'psb',
            'status' => 'pending',
            'planned_cable_m' => 150,
        ])
        ->assertSessionHasNoErrors();

    $workOrder = WorkOrder::query()->sole();

    $this->actingAs($teknisiUser)
        ->put(route('teknisi.work-orders.update', $workOrder), [
            'status' => 'in_progress',
            'planned_cable_m' => 999,
            'cable_used_m' => 140,
        ])
        ->assertSessionHasNoErrors();

    expect($workOrder->fresh()->planned_cable_m)->toBe(150.0)
        ->and($workOrder->fresh()->detail->cable_used_m)->toEqual(140);
});

test('a teknisi cannot change the odp and port the admin planned', function () {
    $teknisiUser = User::factory()->create(['roles' => ['teknisi']]);
    $teknisi = Teknisi::create(['user_id' => $teknisiUser->id, 'name' => 'Teknisi', 'type' => 'psb']);
    $client = createWorkOrderClient();
    $plannedOdp = Odp::factory()->create(['capacity_ports' => 8]);
    $otherOdp = Odp::factory()->create(['capacity_ports' => 8]);

    $this->actingAs(User::factory()->create())
        ->post(route('teknisi.work-orders.store'), [
            'client_id' => $client->id,
            'teknisi_id' => $teknisi->id,
            'type' => 'psb',
            'status' => 'pending',
            'odp_id' => $plannedOdp->id,
            'port_number' => 2,
        ])
        ->assertSessionHasNoErrors();

    $workOrder = WorkOrder::query()->sole();

    $this->actingAs($teknisiUser)
        ->put(route('teknisi.work-orders.update', $workOrder), [
            'status' => 'in_progress',
            'odp_id' => $otherOdp->id,
            'port_number' => 5,
        ])
        ->assertSessionHasNoErrors();

    expect($workOrder->fresh()->detail)
        ->odp_id->toBe($plannedOdp->id)
        ->port_number->toBe(2);
});

test('the teknisi field sheet includes the client address, location, and package', function () {
    $teknisiUser = User::factory()->create(['roles' => ['teknisi']]);
    $teknisi = Teknisi::create(['user_id' => $teknisiUser->id, 'name' => 'Teknisi', 'type' => 'psb']);
    $client = createWorkOrderClient();
    $client->update(['address' => 'Jl. Mawar 1', 'latitude' => -8.1, 'longitude' => 112.2]);

    WorkOrder::create([
        'client_id' => $client->id,
        'teknisi_id' => $teknisi->id,
        'type' => 'psb',
        'status' => 'pending',
        'planned_cable_m' => 120,
    ]);

    $this->actingAs($teknisiUser)
        ->get(route('teknisi.work-orders.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('workOrders.0.client.address', 'Jl. Mawar 1')
            ->where('workOrders.0.client.package.name', 'Paket Test')
            ->where('workOrders.0.planned_cable_m', 120),
        );
});

test('a teknisi cannot change the labour cost the admin entered', function () {
    $teknisiUser = User::factory()->create(['roles' => ['teknisi']]);
    $teknisi = Teknisi::create(['user_id' => $teknisiUser->id, 'name' => 'Teknisi', 'type' => 'psb']);

    $this->actingAs(User::factory()->create())
        ->post(route('teknisi.work-orders.store'), [
            'teknisi_id' => $teknisi->id,
            'type' => 'jaringan',
            'status' => 'pending',
            'planned_cable_m' => 500,
            'labor_cost' => 150000,
        ])
        ->assertSessionHasNoErrors();

    $workOrder = WorkOrder::query()->sole();

    $this->actingAs($teknisiUser)
        ->put(route('teknisi.work-orders.update', $workOrder), [
            'status' => 'completed',
            'cable_used_m' => 15000,
            'labor_cost' => 9999999,
        ])
        ->assertSessionHasNoErrors();

    expect($workOrder->fresh()->total_cost)->toBe(150000.0)
        ->and($workOrder->fresh()->labor_cost)->toBe(150000.0);

    $this->actingAs($teknisiUser)
        ->put(route('teknisi.work-orders.update', $workOrder), [
            'status' => 'completed',
            'cable_used_m' => 50000,
        ])
        ->assertSessionHasErrors('cable_used_m');
});

test('a port taken by a client is rejected for a work order without a client', function () {
    $odp = Odp::factory()->create(['capacity_ports' => 8]);
    $client = createWorkOrderClient();
    OdpPort::create(['odp_id' => $odp->id, 'port_number' => 3, 'client_id' => $client->id]);

    $this->actingAs(User::factory()->create())
        ->post(route('teknisi.work-orders.store'), [
            'type' => 'jaringan',
            'status' => 'pending',
            'odp_id' => $odp->id,
            'port_number' => 3,
        ])
        ->assertSessionHasErrors('port_number');
});

test('a teknisi only receives the clients of their own work orders', function () {
    $teknisiUser = User::factory()->create(['roles' => ['teknisi']]);
    $teknisi = Teknisi::create(['user_id' => $teknisiUser->id, 'name' => 'Teknisi', 'type' => 'psb']);
    $ownClient = createWorkOrderClient();
    Client::create([
        'sales_id' => $ownClient->sales_id,
        'package_id' => $ownClient->package_id,
        'name' => 'Client Orang Lain',
        'status' => 'active',
        'joined_at' => now(),
    ]);

    WorkOrder::create([
        'client_id' => $ownClient->id,
        'teknisi_id' => $teknisi->id,
        'type' => 'psb',
        'status' => 'pending',
    ]);

    $this->actingAs($teknisiUser)
        ->get(route('teknisi.work-orders.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->has('clients', 1)
            ->where('clients.0.id', $ownClient->id),
        );
});

test('a teknisi account without a teknisi profile cannot see or edit any work order', function () {
    $orphanUser = User::factory()->create(['roles' => ['teknisi']]);
    $client = createWorkOrderClient();
    $workOrder = WorkOrder::create([
        'client_id' => $client->id,
        'teknisi_id' => createWorkOrderTeknisi()->id,
        'type' => 'maintenance',
        'status' => 'pending',
    ]);

    $this->actingAs($orphanUser)
        ->get(route('teknisi.work-orders.index'))
        ->assertInertia(fn (Assert $page) => $page->has('workOrders', 0));

    $this->actingAs($orphanUser)
        ->put(route('teknisi.work-orders.update', $workOrder), ['status' => 'completed'])
        ->assertForbidden();

    expect($workOrder->fresh()->status)->toBe('pending');
});

test('a teknisi cannot create or delete work orders — admin only', function () {
    $teknisiUser = User::factory()->create(['roles' => ['teknisi']]);
    $client = createWorkOrderClient();

    $this->actingAs($teknisiUser)
        ->post(route('teknisi.work-orders.store'), [
            'client_id' => $client->id,
            'type' => 'psb',
            'status' => 'pending',
        ])
        ->assertForbidden();

    $workOrder = WorkOrder::create([
        'client_id' => $client->id,
        'type' => 'psb',
        'status' => 'pending',
    ]);

    $this->actingAs($teknisiUser)
        ->delete(route('teknisi.work-orders.destroy', $workOrder))
        ->assertForbidden();
});

test('a work order can be deleted', function () {
    $client = createWorkOrderClient();

    $workOrder = WorkOrder::create([
        'client_id' => $client->id,
        'type' => 'psb',
        'status' => 'pending',
    ]);

    $this->actingAs(User::factory()->create())
        ->delete(route('teknisi.work-orders.destroy', $workOrder))
        ->assertRedirect(route('teknisi.work-orders.index'));

    $this->assertDatabaseMissing('work_orders', ['id' => $workOrder->id]);
});

test('a psb work order has no fixed tariff, whatever the cable length', function () {
    $client = createWorkOrderClient();

    $this->actingAs(User::factory()->create())
        ->post(route('teknisi.work-orders.store'), [
            'client_id' => $client->id,
            'type' => 'psb',
            'status' => 'in_progress',
            'cable_used_m' => 250,
        ])
        ->assertRedirect(route('teknisi.work-orders.index'));

    $workOrder = WorkOrder::query()->sole();

    expect($workOrder->total_cost)->toBe(0.0)
        ->and($workOrder->items()->count())->toBe(0);
});

test('a jaringan work order needs no client and has no per-km tariff', function () {
    $odp = Odp::factory()->create();

    $this->actingAs(User::factory()->create())
        ->post(route('teknisi.work-orders.store'), [
            'type' => 'jaringan',
            'status' => 'completed',
            'odp_id' => $odp->id,
            'planned_cable_m' => 250,
        ])
        ->assertRedirect(route('teknisi.work-orders.index'))
        ->assertSessionHasNoErrors();

    $workOrder = WorkOrder::query()->sole();

    expect($workOrder->client_id)->toBeNull()
        ->and($workOrder->total_cost)->toBe(0.0)
        ->and(OdpPort::count())->toBe(0);
});

test('maintenance and psb work orders still require a client', function (string $type) {
    $this->actingAs(User::factory()->create())
        ->post(route('teknisi.work-orders.store'), [
            'type' => $type,
            'status' => 'pending',
        ])
        ->assertSessionHasErrors('client_id');
})->with(['maintenance', 'psb']);

test('a psb work order without a cable reading costs nothing until a labour cost is entered', function () {
    $client = createWorkOrderClient();

    $this->actingAs(User::factory()->create())
        ->post(route('teknisi.work-orders.store'), [
            'client_id' => $client->id,
            'type' => 'psb',
            'status' => 'pending',
        ]);

    expect(WorkOrder::query()->sole()->total_cost)->toBe(0.0);
});

test('a maintenance work order records the options picked, whose price no longer counts as the teknisi fee', function () {
    $client = createWorkOrderClient();
    $adaptor = DamageItem::factory()->create(['name' => 'Ganti adaptor', 'cost' => 75000]);
    $konektor = DamageItem::factory()->create(['name' => 'Konektor SC', 'cost' => 15000]);

    $this->actingAs(User::factory()->create())
        ->post(route('teknisi.work-orders.store'), [
            'client_id' => $client->id,
            'type' => 'maintenance',
            'status' => 'completed',
            'items' => [
                ['damage_item_id' => $adaptor->id, 'description' => 'Diubah', 'cost' => 1],
                ['damage_item_id' => $konektor->id],
            ],
        ]);

    $workOrder = WorkOrder::query()->sole();

    expect($workOrder->total_cost)->toBe(0.0)
        ->and($workOrder->items()->pluck('description')->all())->toBe(['Ganti adaptor', 'Konektor SC'])
        ->and($workOrder->items()->pluck('damage_item_id')->all())->toBe([$adaptor->id, $konektor->id]);
});

test('updating a maintenance work order replaces its items', function () {
    $client = createWorkOrderClient();
    $admin = User::factory()->create();
    $cekJalur = DamageItem::factory()->create(['name' => 'Cek jalur', 'cost' => 50000]);
    $patchcord = DamageItem::factory()->create(['name' => 'Ganti patchcord', 'cost' => 30000]);

    $this->actingAs($admin)->post(route('teknisi.work-orders.store'), [
        'client_id' => $client->id,
        'type' => 'maintenance',
        'status' => 'pending',
        'items' => [['damage_item_id' => $cekJalur->id]],
    ]);

    $workOrder = WorkOrder::query()->sole();

    $this->actingAs($admin)->put(route('teknisi.work-orders.update', $workOrder), [
        'client_id' => $client->id,
        'type' => 'maintenance',
        'status' => 'in_progress',
        'items' => [['damage_item_id' => $patchcord->id]],
    ]);

    $workOrder->refresh();

    expect($workOrder->total_cost)->toBe(0.0)
        ->and($workOrder->items()->pluck('description')->all())->toBe(['Ganti patchcord']);
});

test('switching a work order to psb drops its maintenance items', function () {
    $client = createWorkOrderClient();
    $admin = User::factory()->create();
    $cekJalur = DamageItem::factory()->create();

    $this->actingAs($admin)->post(route('teknisi.work-orders.store'), [
        'client_id' => $client->id,
        'type' => 'maintenance',
        'status' => 'pending',
        'items' => [['damage_item_id' => $cekJalur->id]],
    ]);

    $workOrder = WorkOrder::query()->sole();

    $this->actingAs($admin)->put(route('teknisi.work-orders.update', $workOrder), [
        'client_id' => $client->id,
        'type' => 'psb',
        'status' => 'pending',
        'items' => [['damage_item_id' => $cekJalur->id]],
    ]);

    $workOrder->refresh();

    expect($workOrder->items()->count())->toBe(0)
        ->and($workOrder->total_cost)->toBe(0.0);
});

test('work order items must come from the active damage item list', function () {
    $client = createWorkOrderClient();
    $inactive = DamageItem::factory()->inactive()->create();

    $this->actingAs(User::factory()->create())
        ->post(route('teknisi.work-orders.store'), [
            'client_id' => $client->id,
            'type' => 'maintenance',
            'status' => 'pending',
            'items' => [
                ['description' => 'Bebas', 'cost' => 50000],
                ['damage_item_id' => $inactive->id],
            ],
        ])
        ->assertSessionHasErrors(['items.0.damage_item_id', 'items.1.damage_item_id']);

    expect(WorkOrder::query()->count())->toBe(0);
});

test('work order index lists only active damage items as options', function () {
    DamageItem::factory()->create(['name' => 'Ganti adaptor']);
    DamageItem::factory()->inactive()->create(['name' => 'Lama']);

    $this->actingAs(User::factory()->create())
        ->get(route('teknisi.work-orders.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->has('damageItemOptions', 1)
            ->where('damageItemOptions.0.name', 'Ganti adaptor'),
        );
});
