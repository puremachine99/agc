<?php

use App\Models\Odp;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

test('guests cannot access the topology page', function () {
    $this->get(route('network.topology'))->assertRedirect(route('login'));
});

test('the old topology-test url redirects to the topology page', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('network.topology-test'))
        ->assertRedirect(route('network.topology'));
});

test('topology page renders the same nested data', function () {
    $odp = Odp::factory()->create(['capacity_ports' => 4]);

    $this->actingAs(User::factory()->create())
        ->get(route('network.topology'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('network/Topology')
            ->has('olts', 1)
            ->has('olts.0.odcs', 1)
            ->has('olts.0.odcs.0.odps', 1)
            ->where('olts.0.odcs.0.odps.0.code', $odp->code),
        );
});

test('topology renders the full olt to client chain', function () {
    $odp = Odp::factory()->create(['capacity_ports' => 4]);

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

    DB::table('clients')->insert([
        'sales_id' => $salesId,
        'package_id' => $packageId,
        'odp_id' => $odp->id,
        'name' => 'Client Topologi',
        'status' => 'active',
        'joined_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->actingAs(User::factory()->create())
        ->get(route('network.topology'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('network/Topology')
            ->has('olts', 1)
            ->has('olts.0.odcs', 1)
            ->has('olts.0.odcs.0.odps', 1)
            ->has('olts.0.odcs.0.odps.0.clients', 1)
            ->where('olts.0.odcs.0.odps.0.clients.0.name', 'Client Topologi'),
        );
});

test('topology sends client coordinates for the map view', function () {
    $odp = Odp::factory()->create(['capacity_ports' => 4]);

    $salesId = DB::table('sales')->insertGetId([
        'user_id' => User::factory()->create()->id,
        'name' => 'Sales Test',
        'status' => 'active',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    DB::table('clients')->insert([
        'sales_id' => $salesId,
        'odp_id' => $odp->id,
        'name' => 'Client Peta',
        'status' => 'active',
        'latitude' => -8.0961234,
        'longitude' => 112.1654321,
        'joined_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->actingAs(User::factory()->create())
        ->get(route('network.topology'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('olts.0.odcs.0.odps.0.clients.0.latitude', -8.0961234)
            ->where('olts.0.odcs.0.odps.0.clients.0.longitude', 112.1654321),
        );
});
