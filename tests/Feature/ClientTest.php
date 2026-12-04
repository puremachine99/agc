<?php

use App\Models\BandwidthSource;
use App\Models\Client;
use App\Models\Odp;
use App\Models\OdpPort;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\ClientPhotoService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

function createTestSalesId(): int
{
    return DB::table('sales')->insertGetId([
        'user_id' => User::factory()->create()->id,
        'name' => 'Sales Test',
        'status' => 'active',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

function createTestPackageId(): int
{
    return DB::table('packages')->insertGetId([
        'name' => 'Paket Test',
        'price' => 100000,
        'is_active' => true,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

function createClientRecord(): int
{
    return DB::table('clients')->insertGetId([
        'sales_id' => createTestSalesId(),
        'package_id' => createTestPackageId(),
        'name' => 'Client Test',
        'router_ip' => '10.0.0.1',
        'status' => 'active',
        'joined_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

test('guests cannot access client index', function () {
    $this->get(route('clients.index'))->assertRedirect(route('login'));
});

test('client index renders with sales and package relations', function () {
    $clientId = createClientRecord();

    $this->actingAs(User::factory()->create())
        ->get(route('clients.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('clients/Index')
            ->has('clients.data', 1)
            ->where('clients.data.0.id', $clientId)
            ->where('clients.data.0.name', 'Client Test')
            ->where('clients.data.0.sales.name', 'Sales Test')
            ->where('clients.data.0.package.name', 'Paket Test')
            ->where('stats', ['total' => 1, 'active' => 1, 'inactive' => 0])
            // The heavy history is not part of the list any more.
            ->missing('clients.data.0.invoices')
            ->missing('clients.data.0.work_orders')
            ->missing('clients.data.0.photos'),
        );
});

test('the client detail endpoint returns invoice and payment history', function () {
    $clientId = createClientRecord();

    $invoiceId = DB::table('invoices')->insertGetId([
        'client_id' => $clientId,
        'period_month' => 7,
        'period_year' => 2026,
        'amount' => 100000,
        'status' => 'paid',
        'due_date' => now(),
        'paid_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    DB::table('payments')->insert([
        'invoice_id' => $invoiceId,
        'method' => 'cash',
        'amount' => 100000,
        'paid_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->actingAs(User::factory()->create())
        ->getJson(route('clients.show', $clientId))
        ->assertOk()
        ->assertJsonCount(1, 'invoices')
        ->assertJsonPath('invoices.0.status', 'paid')
        ->assertJsonCount(1, 'invoices.0.payments')
        ->assertJsonPath('invoices.0.payments.0.method', 'cash');
});

test('a client can be created with full address details', function () {
    $salesId = createTestSalesId();
    $packageId = createTestPackageId();

    $this->actingAs(User::factory()->create())
        ->post(route('clients.store'), [
            'sales_id' => $salesId,
            'package_id' => $packageId,
            'name' => 'Client Baru',
            'phone' => '081234567890',
            'address' => 'Jl. Contoh No. 1',
            'district' => 'Kanigoro',
            'city' => 'Kabupaten Blitar',
            'province' => 'Jawa Timur',
            'latitude' => -8.0954,
            'longitude' => 112.1609,
            'router_ip' => '172.20.33.99',
            'status' => 'active',
            'joined_at' => now()->toDateString(),
        ])
        ->assertRedirect(route('clients.index'));

    $this->assertDatabaseHas('clients', [
        'name' => 'Client Baru',
        'district' => 'Kanigoro',
        'city' => 'Kabupaten Blitar',
        'province' => 'Jawa Timur',
    ]);
});

test('a client can be created with a modem serial number', function () {
    $salesId = createTestSalesId();
    $packageId = createTestPackageId();

    $this->actingAs(User::factory()->create())
        ->post(route('clients.store'), [
            'sales_id' => $salesId,
            'package_id' => $packageId,
            'name' => 'Client Baru',
            'modem_sn' => 'HWTC12345678',
            'status' => 'active',
            'joined_at' => now()->toDateString(),
        ])
        ->assertRedirect(route('clients.index'));

    $this->assertDatabaseHas('clients', [
        'name' => 'Client Baru',
        'modem_sn' => 'HWTC12345678',
    ]);
});

test('a client requires a valid sales and an existing package when one is given', function () {
    $this->actingAs(User::factory()->create())
        ->post(route('clients.store'), [
            'sales_id' => 9999,
            'package_id' => 9999,
            'name' => 'Client Invalid',
            'status' => 'active',
            'joined_at' => now()->toDateString(),
        ])
        ->assertSessionHasErrors(['sales_id', 'package_id']);
});

test('a client can be updated', function () {
    $clientId = createClientRecord();
    $client = Client::findOrFail($clientId);

    $this->actingAs(User::factory()->create())
        ->put(route('clients.update', $client), [
            'sales_id' => $client->sales_id,
            'package_id' => $client->package_id,
            'name' => 'Client Diubah',
            'city' => 'Kota Blitar',
            'province' => 'Jawa Timur',
            'status' => 'suspended',
            'joined_at' => $client->joined_at->toDateString(),
        ])
        ->assertRedirect(route('clients.index'));

    expect($client->fresh()->name)->toBe('Client Diubah');
    expect($client->fresh()->status)->toBe('suspended');
    expect($client->fresh()->city)->toBe('Kota Blitar');
});

test('a client can be created and assigned to an odp with free capacity', function () {
    $salesId = createTestSalesId();
    $packageId = createTestPackageId();
    $odp = Odp::factory()->create(['capacity_ports' => 8]);

    $this->actingAs(User::factory()->create())
        ->post(route('clients.store'), [
            'sales_id' => $salesId,
            'package_id' => $packageId,
            'odp_id' => $odp->id,
            'name' => 'Client PON',
            'status' => 'active',
            'joined_at' => now()->toDateString(),
        ])
        ->assertRedirect(route('clients.index'));

    $this->assertDatabaseHas('clients', ['name' => 'Client PON', 'odp_id' => $odp->id]);
});

test('a client can be created with a specific odp port and cable length', function () {
    $salesId = createTestSalesId();
    $packageId = createTestPackageId();
    $odp = Odp::factory()->create(['capacity_ports' => 8]);

    $this->actingAs(User::factory()->create())
        ->post(route('clients.store'), [
            'sales_id' => $salesId,
            'package_id' => $packageId,
            'odp_id' => $odp->id,
            'port_number' => 3,
            'cable_used_m' => 32.5,
            'name' => 'Client Port',
            'status' => 'active',
            'joined_at' => now()->toDateString(),
        ])
        ->assertRedirect(route('clients.index'));

    $client = Client::where('name', 'Client Port')->firstOrFail();
    $port = OdpPort::where('client_id', $client->id)->first();

    expect($port)->not->toBeNull()
        ->and($port->odp_id)->toBe($odp->id)
        ->and($port->port_number)->toBe(3)
        ->and($port->cable_used_m)->toBe(32.5);
});

test('a new odp port defaults its label to the client name', function () {
    $salesId = createTestSalesId();
    $packageId = createTestPackageId();
    $odp = Odp::factory()->create(['capacity_ports' => 8]);

    $this->actingAs(User::factory()->create())
        ->post(route('clients.store'), [
            'sales_id' => $salesId,
            'package_id' => $packageId,
            'odp_id' => $odp->id,
            'port_number' => 3,
            'name' => 'Client Otomatis',
            'status' => 'active',
            'joined_at' => now()->toDateString(),
        ])
        ->assertRedirect(route('clients.index'));

    $client = Client::where('name', 'Client Otomatis')->firstOrFail();
    $port = OdpPort::where('client_id', $client->id)->firstOrFail();

    expect($port->label)->toBe('Client Otomatis');
});

test('a manually edited port label is not overwritten when the client is saved again', function () {
    $odp = Odp::factory()->create(['capacity_ports' => 8]);

    $clientId = DB::table('clients')->insertGetId([
        'sales_id' => createTestSalesId(),
        'package_id' => createTestPackageId(),
        'odp_id' => $odp->id,
        'name' => 'Client Label',
        'status' => 'active',
        'joined_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $client = Client::findOrFail($clientId);

    OdpPort::create([
        'odp_id' => $odp->id,
        'port_number' => 2,
        'client_id' => $client->id,
        'label' => 'Nama Custom Dari Topologi',
    ]);

    $this->actingAs(User::factory()->create())
        ->put(route('clients.update', $client), [
            'sales_id' => $client->sales_id,
            'package_id' => $client->package_id,
            'odp_id' => $odp->id,
            'port_number' => 2,
            'cable_used_m' => 55,
            'name' => $client->name,
            'status' => 'active',
            'joined_at' => $client->joined_at->toDateString(),
        ])
        ->assertRedirect(route('clients.index'));

    $port = OdpPort::where('client_id', $client->id)->firstOrFail();

    expect($port->label)->toBe('Nama Custom Dari Topologi');
});

test('updating a client can change its recorded cable length', function () {
    $odp = Odp::factory()->create(['capacity_ports' => 8]);

    $clientId = DB::table('clients')->insertGetId([
        'sales_id' => createTestSalesId(),
        'package_id' => createTestPackageId(),
        'odp_id' => $odp->id,
        'name' => 'Client Kabel',
        'status' => 'active',
        'joined_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $client = Client::findOrFail($clientId);

    OdpPort::create([
        'odp_id' => $odp->id,
        'port_number' => 2,
        'client_id' => $client->id,
        'cable_brought_m' => 20,
        'cable_remaining_m' => 0,
    ]);

    $this->actingAs(User::factory()->create())
        ->put(route('clients.update', $client), [
            'sales_id' => $client->sales_id,
            'package_id' => $client->package_id,
            'odp_id' => $odp->id,
            'port_number' => 2,
            'cable_used_m' => 55,
            'name' => $client->name,
            'status' => 'active',
            'joined_at' => $client->joined_at->toDateString(),
        ])
        ->assertRedirect(route('clients.index'));

    $port = OdpPort::where('client_id', $client->id)->firstOrFail();

    expect($port->cable_used_m)->toBe(55.0);
});

test('a client cannot take a port already used by another client on the same odp', function () {
    $salesId = createTestSalesId();
    $packageId = createTestPackageId();
    $odp = Odp::factory()->create(['capacity_ports' => 8]);
    $otherClientId = DB::table('clients')->insertGetId([
        'sales_id' => $salesId,
        'package_id' => $packageId,
        'odp_id' => $odp->id,
        'name' => 'Client Pemilik Port',
        'status' => 'active',
        'joined_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    OdpPort::create(['odp_id' => $odp->id, 'port_number' => 3, 'client_id' => $otherClientId]);

    $this->actingAs(User::factory()->create())
        ->post(route('clients.store'), [
            'sales_id' => $salesId,
            'package_id' => $packageId,
            'odp_id' => $odp->id,
            'port_number' => 3,
            'name' => 'Client Baru',
            'status' => 'active',
            'joined_at' => now()->toDateString(),
        ])
        ->assertSessionHasErrors('port_number');
});

test('a client cannot take a port number beyond the odp capacity', function () {
    $salesId = createTestSalesId();
    $packageId = createTestPackageId();
    $odp = Odp::factory()->create(['capacity_ports' => 4]);

    $this->actingAs(User::factory()->create())
        ->post(route('clients.store'), [
            'sales_id' => $salesId,
            'package_id' => $packageId,
            'odp_id' => $odp->id,
            'port_number' => 5,
            'name' => 'Client Baru',
            'status' => 'active',
            'joined_at' => now()->toDateString(),
        ])
        ->assertSessionHasErrors('port_number');
});

test('moving a client to a different port on the same odp is allowed', function () {
    $odp = Odp::factory()->create(['capacity_ports' => 8]);

    $clientId = DB::table('clients')->insertGetId([
        'sales_id' => createTestSalesId(),
        'package_id' => createTestPackageId(),
        'odp_id' => $odp->id,
        'name' => 'Client Pindah Port',
        'status' => 'active',
        'joined_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $client = Client::findOrFail($clientId);

    OdpPort::create(['odp_id' => $odp->id, 'port_number' => 2, 'client_id' => $client->id]);

    $this->actingAs(User::factory()->create())
        ->put(route('clients.update', $client), [
            'sales_id' => $client->sales_id,
            'package_id' => $client->package_id,
            'odp_id' => $odp->id,
            'port_number' => 5,
            'name' => $client->name,
            'status' => 'active',
            'joined_at' => $client->joined_at->toDateString(),
        ])
        ->assertRedirect(route('clients.index'));

    expect(OdpPort::where('client_id', $client->id)->count())->toBe(1);
    expect(OdpPort::where('client_id', $client->id)->first()->port_number)->toBe(5);
});

test('clearing a client\'s port frees it up', function () {
    $odp = Odp::factory()->create(['capacity_ports' => 8]);

    $clientId = DB::table('clients')->insertGetId([
        'sales_id' => createTestSalesId(),
        'package_id' => createTestPackageId(),
        'odp_id' => $odp->id,
        'name' => 'Client Lepas Port',
        'status' => 'active',
        'joined_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $client = Client::findOrFail($clientId);

    OdpPort::create(['odp_id' => $odp->id, 'port_number' => 2, 'client_id' => $client->id]);

    $this->actingAs(User::factory()->create())
        ->put(route('clients.update', $client), [
            'sales_id' => $client->sales_id,
            'package_id' => $client->package_id,
            'odp_id' => $odp->id,
            'name' => $client->name,
            'status' => 'active',
            'joined_at' => $client->joined_at->toDateString(),
        ])
        ->assertRedirect(route('clients.index'));

    expect(OdpPort::where('client_id', $client->id)->exists())->toBeFalse();
});

test('a client cannot be assigned to a full odp', function () {
    $salesId = createTestSalesId();
    $packageId = createTestPackageId();
    $odp = Odp::factory()->create(['capacity_ports' => 1]);

    DB::table('clients')->insert([
        'sales_id' => $salesId,
        'package_id' => $packageId,
        'odp_id' => $odp->id,
        'name' => 'Client Pertama',
        'status' => 'active',
        'joined_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->actingAs(User::factory()->create())
        ->post(route('clients.store'), [
            'sales_id' => $salesId,
            'package_id' => $packageId,
            'odp_id' => $odp->id,
            'name' => 'Client Kedua',
            'status' => 'active',
            'joined_at' => now()->toDateString(),
        ])
        ->assertSessionHasErrors('odp_id');
});

test('updating a client without changing its full odp is still allowed', function () {
    $odp = Odp::factory()->create(['capacity_ports' => 1]);

    $clientId = DB::table('clients')->insertGetId([
        'sales_id' => createTestSalesId(),
        'package_id' => createTestPackageId(),
        'odp_id' => $odp->id,
        'name' => 'Client Existing',
        'status' => 'active',
        'joined_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $client = Client::findOrFail($clientId);

    $this->actingAs(User::factory()->create())
        ->put(route('clients.update', $client), [
            'sales_id' => $client->sales_id,
            'package_id' => $client->package_id,
            'odp_id' => $odp->id,
            'name' => 'Client Existing Updated',
            'status' => 'active',
            'joined_at' => $client->joined_at->toDateString(),
        ])
        ->assertRedirect(route('clients.index'));

    expect($client->fresh()->name)->toBe('Client Existing Updated');
});

test('a sales user cannot access the admin client pages — they use /sales/clients instead', function () {
    $salesUser = User::factory()->create(['roles' => ['sales']]);
    $clientId = createClientRecord();
    $client = Client::findOrFail($clientId);

    $this->actingAs($salesUser)->get(route('clients.index'))->assertForbidden();

    $this->actingAs($salesUser)
        ->post(route('clients.store'), [
            'sales_id' => $client->sales_id,
            'package_id' => $client->package_id,
            'name' => 'Client Coba Tampar',
            'status' => 'active',
            'joined_at' => now()->toDateString(),
        ])
        ->assertForbidden();

    $this->actingAs($salesUser)
        ->put(route('clients.update', $client), [
            'sales_id' => $client->sales_id,
            'package_id' => $client->package_id,
            'name' => 'Coba Ubah',
            'status' => 'active',
            'joined_at' => $client->joined_at->toDateString(),
        ])
        ->assertForbidden();

    expect($client->fresh()->name)->not->toBe('Coba Ubah');
});

test('deleting a client only moves it to the trash — the row is kept', function () {
    $clientId = createClientRecord();
    $client = Client::findOrFail($clientId);

    $this->actingAs(User::factory()->create())
        ->delete("/adminstb/clients/{$client->id}")
        ->assertRedirect();

    $this->assertDatabaseHas('clients', ['id' => $clientId]);
    $this->assertSoftDeleted('clients', ['id' => $clientId]);
});

test('the client detail endpoint returns work orders for the combined activity history', function () {
    $clientId = createClientRecord();

    WorkOrder::create(['client_id' => $clientId, 'type' => 'maintenance', 'status' => 'completed', 'completed_at' => now(), 'notes' => 'Ganti adaptor']);
    WorkOrder::create(['client_id' => $clientId, 'type' => 'psb', 'status' => 'completed', 'completed_at' => now()->subMonth()]);

    $this->actingAs(User::factory()->create())
        ->getJson(route('clients.show', $clientId))
        ->assertOk()
        ->assertJsonCount(2, 'work_orders')
        ->assertJsonPath('work_orders.0.notes', 'Ganti adaptor');
});

test('a client can be created without a package and gets one later', function () {
    $salesId = createTestSalesId();
    $admin = User::factory()->create();

    $this->actingAs($admin)
        ->post(route('clients.store'), [
            'sales_id' => $salesId,
            'package_id' => '',
            'name' => 'Client Tanpa Paket',
            'status' => 'pending_installation',
            'joined_at' => now()->toDateString(),
        ])
        ->assertSessionHasNoErrors();

    $client = Client::query()->where('name', 'Client Tanpa Paket')->sole();

    expect($client->package_id)->toBeNull();

    $packageId = createTestPackageId();

    $this->actingAs($admin)
        ->put(route('clients.update', $client), [
            'sales_id' => $salesId,
            'package_id' => $packageId,
            'name' => 'Client Tanpa Paket',
            'status' => 'active',
            'joined_at' => now()->toDateString(),
        ])
        ->assertSessionHasNoErrors();

    expect($client->fresh()->package_id)->toBe($packageId);
});
test('client index flags active clients sharing an ip router or modem serial number', function () {
    $salesId = createTestSalesId();
    $packageId = createTestPackageId();

    $makeClient = fn (string $name, ?string $ip, ?string $sn, string $status = 'active') => Client::create([
        'sales_id' => $salesId,
        'package_id' => $packageId,
        'name' => $name,
        'router_ip' => $ip,
        'modem_sn' => $sn,
        'status' => $status,
        'joined_at' => now(),
    ]);

    $budi = $makeClient('Budi', '172.20.33.10', 'ZTEG0001');
    $sari = $makeClient('Sari', '172.20.33.10', 'ZTEG0002');
    $joko = $makeClient('Joko', '172.20.33.11', 'zteg0002 ');
    $unique = $makeClient('Unik', '172.20.33.12', 'ZTEG0003');
    $suspended = $makeClient('Isolir', '172.20.33.12', 'ZTEG0003', 'suspended');

    $this->actingAs(User::factory()->create())
        ->get(route('clients.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where("networkConflicts.{$budi->id}", ['IP router 172.20.33.10 sama dengan Sari'])
            ->where("networkConflicts.{$sari->id}", [
                'IP router 172.20.33.10 sama dengan Budi',
                'SN modem ZTEG0002 sama dengan Joko',
            ])
            ->where("networkConflicts.{$joko->id}", ['SN modem zteg0002  sama dengan Sari'])
            ->missing("networkConflicts.{$unique->id}")
            ->missing("networkConflicts.{$suspended->id}"),
        );
});

/**
 * @return array<string, mixed>
 */
function clientUpdatePayload(Client $client, array $overrides = []): array
{
    return [
        'sales_id' => $client->sales_id,
        'package_id' => $client->package_id,
        'name' => $client->name,
        'joined_at' => $client->joined_at->toDateString(),
        ...$overrides,
    ];
}

test('deactivating a client keeps its ip router and modem serial number as a record', function () {
    $client = Client::findOrFail(createClientRecord());
    $client->update(['modem_sn' => 'HWTC12345678']);

    $this->actingAs(User::factory()->create())
        ->put(route('clients.update', $client), clientUpdatePayload($client, [
            'router_ip' => '10.0.0.1',
            'modem_sn' => 'HWTC12345678',
            'status' => 'inactive',
        ]))
        ->assertRedirect(route('clients.index'));

    expect($client->fresh())
        ->status->toBe('inactive')
        ->router_ip->toBe('10.0.0.1')
        ->modem_sn->toBe('HWTC12345678');
});

test('a withdrawn client does not clash with the client now using its ip and modem', function () {
    $withdrawn = Client::findOrFail(createClientRecord());
    $withdrawn->update(['status' => 'inactive', 'router_ip' => '10.0.0.9', 'modem_sn' => 'ZTEG0001']);

    $newOwner = Client::findOrFail(createClientRecord());
    $newOwner->update(['router_ip' => '10.0.0.9', 'modem_sn' => 'ZTEG0001']);

    $this->actingAs(User::factory()->create())
        ->get(route('clients.index'))
        ->assertInertia(fn ($page) => $page->missing("networkConflicts.{$newOwner->id}"));
});

test('reactivating a client is refused while its old ip or modem is used by another active client', function () {
    $withdrawn = Client::findOrFail(createClientRecord());
    $withdrawn->update(['status' => 'inactive', 'router_ip' => '10.0.0.9', 'modem_sn' => 'ZTEG0001']);

    $newOwner = Client::findOrFail(createClientRecord());
    $newOwner->update(['name' => 'Pemakai Baru', 'router_ip' => '10.0.0.9', 'modem_sn' => 'zteg0001 ']);

    $this->actingAs(User::factory()->create())
        ->put(route('clients.update', $withdrawn), clientUpdatePayload($withdrawn, ['status' => 'active']))
        ->assertSessionHasErrors(['router_ip', 'modem_sn']);

    expect($withdrawn->fresh()->status)->toBe('inactive');

    $this->put(route('clients.update', $withdrawn), clientUpdatePayload($withdrawn, [
        'status' => 'active',
        'router_ip' => '10.0.0.77',
        'modem_sn' => 'ZTEG7777',
    ]))->assertSessionHasNoErrors();

    expect($withdrawn->fresh())
        ->status->toBe('active')
        ->router_ip->toBe('10.0.0.77')
        ->modem_sn->toBe('ZTEG7777');
});

test('reactivating a client brings back its old ip and modem when nobody took them', function () {
    $withdrawn = Client::findOrFail(createClientRecord());
    $withdrawn->update(['status' => 'inactive', 'router_ip' => '10.0.0.9', 'modem_sn' => 'ZTEG0001']);

    // The form sends no ip/sn while they are locked, so only the status is sent.
    $this->actingAs(User::factory()->create())
        ->put(route('clients.update', $withdrawn), clientUpdatePayload($withdrawn, ['status' => 'active']))
        ->assertSessionHasNoErrors();

    expect($withdrawn->fresh())
        ->status->toBe('active')
        ->router_ip->toBe('10.0.0.9')
        ->modem_sn->toBe('ZTEG0001');
});

test('suspending a client keeps its ip router and modem serial number', function () {
    $client = Client::findOrFail(createClientRecord());

    $client->update(['status' => 'suspended', 'modem_sn' => 'HWTC12345678']);

    expect($client->fresh())
        ->router_ip->toBe('10.0.0.1')
        ->modem_sn->toBe('HWTC12345678');
});

test('the client list is paginated, searchable, filterable and sortable on the server', function () {
    $salesId = createTestSalesId();
    $packageId = createTestPackageId();

    $make = fn (string $name, string $status = 'active', ?string $ip = null) => Client::create([
        'sales_id' => $salesId, 'package_id' => $packageId, 'name' => $name, 'router_ip' => $ip,
        'status' => $status, 'joined_at' => now(),
    ]);

    $make('Citra', 'active', '10.1.1.3');
    $make('Ani', 'inactive', '10.1.1.1');
    $make('Budi', 'active', '10.1.1.2');

    $admin = User::factory()->create();
    $total = fn (array $query) => $this->actingAs($admin)->get(route('clients.index', $query))->viewData('page')['props']['clients']['total'];

    expect($total(['status' => 'active']))->toBe(2)
        ->and($total(['search' => 'ani']))->toBe(1)
        ->and($total(['search' => '10.1.1']))->toBe(3)
        ->and($total(['sales_id' => $salesId]))->toBe(3)
        ->and($total(['sales_id' => $salesId + 99]))->toBe(0)
        ->and($total(['status' => 'bogus', 'per_page' => 9999]))->toBe(3);

    $this->actingAs($admin)
        ->get(route('clients.index', ['sort' => 'name', 'direction' => 'desc', 'per_page' => 10]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('clients.data.0.name', 'Citra')
            ->where('clients.data.2.name', 'Ani')
            ->where('stats', ['total' => 3, 'active' => 2, 'inactive' => 1]));

    foreach (['package', 'sales', 'collector', 'router_ip', 'modem_sn', 'status', 'joined_at', 'id'] as $sort) {
        $this->actingAs($admin)->get(route('clients.index', ['sort' => $sort]))->assertOk();
    }
});

test('suspended clients are hidden from the client list unless that status is picked', function () {
    $salesId = createTestSalesId();
    $packageId = createTestPackageId();

    foreach (['active', 'suspended', 'inactive'] as $status) {
        Client::create(['sales_id' => $salesId, 'package_id' => $packageId, 'name' => 'Jiono', 'status' => $status, 'joined_at' => now()]);
    }

    $admin = User::factory()->create();
    $statuses = fn (array $query) => collect($this->actingAs($admin)->get(route('clients.index', $query))->viewData('page')['props']['clients']['data'])->pluck('status')->sort()->values()->all();

    expect($statuses(['search' => 'jiono']))->toBe(['active', 'inactive'])
        ->and($statuses(['search' => 'jiono', 'status' => 'suspended']))->toBe(['suspended']);
});

test('a network conflict is flagged even when the other client is on another page', function () {
    $salesId = createTestSalesId();
    $packageId = createTestPackageId();

    foreach (['Ani', 'Budi'] as $name) {
        Client::create(['sales_id' => $salesId, 'package_id' => $packageId, 'name' => $name, 'router_ip' => '172.20.0.5', 'status' => 'active', 'joined_at' => now()]);
    }

    $ani = Client::where('name', 'Ani')->sole();

    // The search narrows the page to Ani alone, so Budi is "elsewhere".
    $this->actingAs(User::factory()->create())
        ->get(route('clients.index', ['search' => 'Ani']))
        ->assertInertia(fn (Assert $page) => $page
            ->has('clients.data', 1)
            ->where("networkConflicts.{$ani->id}", ['IP router 172.20.0.5 sama dengan Budi']));
});

test('a client can be opened for editing from an edit link even when it is not on the current page', function () {
    $clientId = createClientRecord();

    $this->actingAs(User::factory()->create())
        ->get(route('clients.index', ['edit' => $clientId, 'search' => 'tidak ada yang cocok']))
        ->assertInertia(fn (Assert $page) => $page
            ->has('clients.data', 0)
            ->where('editClient.id', $clientId)
            ->where('editClient.name', 'Client Test'));

    $this->actingAs(User::factory()->create())
        ->get(route('clients.index'))
        ->assertInertia(fn (Assert $page) => $page->where('editClient', null));
});

test('updating a client returns to the list state the admin was on', function () {
    $client = Client::findOrFail(createClientRecord());

    $this->actingAs(User::factory()->create())
        ->from(route('clients.index', ['status' => 'active', 'page' => 2]))
        ->put(route('clients.update', $client), [
            'sales_id' => $client->sales_id,
            'package_id' => $client->package_id,
            'name' => 'Nama Baru',
            'status' => 'active',
            'joined_at' => $client->joined_at->toDateString(),
        ])
        ->assertRedirect(route('clients.index', ['status' => 'active', 'page' => 2]));
});

test('the client detail endpoint needs the clients.view permission', function () {
    $clientId = createClientRecord();

    $this->actingAs(User::factory()->create(['roles' => ['collector']]))
        ->getJson(route('clients.show', $clientId))
        ->assertForbidden();
});

test('an admin adds house photos when creating and editing a client, stored on the server', function () {
    Storage::fake('public');
    $salesId = createTestSalesId();
    $packageId = createTestPackageId();
    $admin = User::factory()->create();

    $this->actingAs($admin)
        ->post(route('clients.store'), [
            'sales_id' => $salesId,
            'package_id' => $packageId,
            'name' => 'Client Foto',
            'status' => 'active',
            'joined_at' => now()->toDateString(),
            'fotos' => [UploadedFile::fake()->image('depan.jpg'), UploadedFile::fake()->image('samping.jpg')],
        ])
        ->assertSessionHasNoErrors();

    $client = Client::where('name', 'Client Foto')->sole();

    $this->actingAs($admin)
        ->put(route('clients.update', $client), [
            'sales_id' => $salesId,
            'package_id' => $packageId,
            'name' => 'Client Foto',
            'status' => 'active',
            'joined_at' => now()->toDateString(),
            'fotos' => [UploadedFile::fake()->image('baru.jpg')],
        ])
        ->assertSessionHasNoErrors();

    expect($client->photos()->count())->toBe(3)
        ->and(Storage::disk('public')->allFiles('client-photos'))->toHaveCount(3)
        ->and($client->photos()->first()->foto_link)->toContain('/storage/client-photos/');
});

test('an admin deletes a client photo along with its file', function () {
    Storage::fake('public');
    $client = Client::findOrFail(createClientRecord());
    app(ClientPhotoService::class)->upload($client, [UploadedFile::fake()->image('depan.jpg')]);
    $photo = $client->photos()->sole();

    $this->actingAs(User::factory()->create())
        ->delete(route('clients.photos.destroy', [$client, $photo]))
        ->assertRedirect();

    expect($client->photos()->count())->toBe(0)
        ->and(Storage::disk('public')->allFiles('client-photos'))->toHaveCount(0);
});

test('a photo of another client cannot be deleted through this client', function () {
    $client = Client::findOrFail(createClientRecord());
    $other = Client::findOrFail(createClientRecord());
    $photo = $other->photos()->create(['foto_link' => 'https://example.test/foto.jpg']);

    $this->actingAs(User::factory()->create())
        ->delete(route('clients.photos.destroy', [$client, $photo]))
        ->assertNotFound();

    expect($photo->fresh())->not->toBeNull();
});

test('only images are accepted as client photos', function () {
    $this->actingAs(User::factory()->create())
        ->post(route('clients.store'), [
            'sales_id' => createTestSalesId(),
            'package_id' => createTestPackageId(),
            'name' => 'Client Dokumen',
            'status' => 'active',
            'joined_at' => now()->toDateString(),
            'fotos' => [UploadedFile::fake()->create('ktp.pdf', 10, 'application/pdf')],
        ])
        ->assertSessionHasErrors('fotos.0');

    expect(Client::where('name', 'Client Dokumen')->exists())->toBeFalse();
});

test('an admin filters the client list by the month clients were installed', function () {
    $salesId = createTestSalesId();
    $packageId = createTestPackageId();

    foreach ([['Oktober Satu', '2026-10-02'], ['Oktober Dua', '2026-10-31'], ['November', '2026-11-01']] as [$name, $joinedAt]) {
        Client::create(['sales_id' => $salesId, 'package_id' => $packageId, 'name' => $name, 'status' => 'active', 'joined_at' => $joinedAt]);
    }

    $this->actingAs(User::factory()->create(['roles' => ['admin']]))
        ->get(route('clients.index', ['joined' => '2026-10']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('filters.joined', '2026-10')
            ->has('clients.data', 2)
            ->where('joinedOptions', ['2026-11', '2026-10']));
});

test('a client can be pinned to a bandwidth source from the edit form', function () {
    $client = Client::findOrFail(createClientRecord());
    $source = BandwidthSource::factory()->create();

    $payload = [
        'sales_id' => $client->sales_id,
        'package_id' => $client->package_id,
        'name' => $client->name,
        'status' => 'active',
        'joined_at' => $client->joined_at->toDateString(),
        'bandwidth_source_id' => $source->id,
    ];

    $this->actingAs(User::factory()->create())
        ->put(route('clients.update', $client), $payload)
        ->assertSessionHasNoErrors();
    expect($client->fresh()->bandwidth_source_id)->toBe($source->id);

    $this->actingAs(User::factory()->create())
        ->put(route('clients.update', $client), [...$payload, 'bandwidth_source_id' => ''])
        ->assertSessionHasNoErrors();
    expect($client->fresh()->bandwidth_source_id)->toBeNull();
});
