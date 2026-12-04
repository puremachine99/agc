<?php

use App\Models\Client;
use App\Models\Odp;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

function createTechnicalClient(array $overrides = []): Client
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

    return Client::create(array_merge([
        'sales_id' => $salesId,
        'package_id' => $packageId,
        'name' => 'Client Test',
        'status' => 'active',
        'joined_at' => now(),
    ], $overrides));
}

test('guests cannot access the teknisi client technical page', function () {
    $this->get(route('teknisi.clients.index'))->assertRedirect(route('login'));
});

test('a non-teknisi, non-admin role cannot access it', function () {
    $this->actingAs(User::factory()->create(['roles' => ['sales']]))
        ->get(route('teknisi.clients.index'))
        ->assertForbidden();
});

test('teknisi client technical index renders every active client regardless of sales owner', function () {
    createTechnicalClient(['name' => 'Client Aktif']);
    createTechnicalClient(['name' => 'Client Nonaktif', 'status' => 'inactive']);

    $this->actingAs(User::factory()->create(['roles' => ['admin']]))
        ->get(route('teknisi.clients.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('teknisi/Clients')
            ->has('clients', 1)
            ->where('clients.0.name', 'Client Aktif')
        );
});

test('a teknisi can set a client\'s odp connection and router ip', function () {
    $client = createTechnicalClient();
    $odp = Odp::factory()->create(['capacity_ports' => 8]);

    $this->actingAs(User::factory()->create(['roles' => ['admin']]))
        ->put(route('teknisi.clients.update', $client), [
            'odp_id' => $odp->id,
            'router_ip' => '172.20.33.99',
        ])
        ->assertRedirect(route('teknisi.clients.index'));

    expect($client->fresh()->odp_id)->toBe($odp->id)
        ->and($client->fresh()->router_ip)->toBe('172.20.33.99');
});

test('a teknisi cannot connect a client to a full odp', function () {
    $odp = Odp::factory()->create(['capacity_ports' => 1]);
    createTechnicalClient(['odp_id' => $odp->id]);
    $client = createTechnicalClient();

    $this->actingAs(User::factory()->create(['roles' => ['admin']]))
        ->put(route('teknisi.clients.update', $client), [
            'odp_id' => $odp->id,
            'router_ip' => '10.0.0.1',
        ])
        ->assertSessionHasErrors('odp_id');
});

test('updating a client without changing its full odp is still allowed', function () {
    $odp = Odp::factory()->create(['capacity_ports' => 1]);
    $client = createTechnicalClient(['odp_id' => $odp->id]);

    $this->actingAs(User::factory()->create(['roles' => ['admin']]))
        ->put(route('teknisi.clients.update', $client), [
            'odp_id' => $odp->id,
            'router_ip' => '10.0.0.2',
        ])
        ->assertRedirect(route('teknisi.clients.index'));

    expect($client->fresh()->router_ip)->toBe('10.0.0.2');
});

test('this page only touches odp and router ip, never sales/package/status', function () {
    $client = createTechnicalClient(['status' => 'active']);
    $originalSalesId = $client->sales_id;
    $originalPackageId = $client->package_id;

    $this->actingAs(User::factory()->create(['roles' => ['admin']]))
        ->put(route('teknisi.clients.update', $client), [
            'router_ip' => '10.0.0.5',
        ])
        ->assertRedirect();

    $fresh = $client->fresh();
    expect($fresh->sales_id)->toBe($originalSalesId)
        ->and($fresh->package_id)->toBe($originalPackageId)
        ->and($fresh->status)->toBe('active')
        ->and($fresh->router_ip)->toBe('10.0.0.5');
});

test('an admin can also update client technical info from this page', function () {
    $client = createTechnicalClient();

    $this->actingAs(User::factory()->create(['roles' => ['admin']]))
        ->put(route('teknisi.clients.update', $client), [
            'router_ip' => '10.0.0.9',
        ])
        ->assertRedirect();

    expect($client->fresh()->router_ip)->toBe('10.0.0.9');
});
