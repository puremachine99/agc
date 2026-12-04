<?php

use App\Models\Client;
use App\Models\Odc;
use App\Models\Odp;
use App\Models\Olt;
use App\Models\Package;
use App\Models\Sales;
use App\Models\User;

test('guests cannot update node positions', function () {
    $olt = Olt::factory()->create();

    $this->patch(route('network.topology.olts.position', $olt), [
        'diagram_x' => 100,
        'diagram_y' => 200,
    ])->assertRedirect(route('login'));
});

test('an olt position can be updated', function () {
    $olt = Olt::factory()->create();

    $this->actingAs(User::factory()->create())
        ->patch(route('network.topology.olts.position', $olt), [
            'diagram_x' => 123.5,
            'diagram_y' => 456.75,
        ])
        ->assertOk()
        ->assertJson(['success' => true]);

    expect($olt->fresh()->diagram_x)->toBe(123.5);
    expect($olt->fresh()->diagram_y)->toBe(456.75);
});

test('an odc position can be updated', function () {
    $odc = Odc::factory()->create();

    $this->actingAs(User::factory()->create())
        ->patch(route('network.topology.odcs.position', $odc), [
            'diagram_x' => 10,
            'diagram_y' => 20,
        ])
        ->assertOk();

    expect($odc->fresh()->diagram_x)->toBe(10.0);
    expect($odc->fresh()->diagram_y)->toBe(20.0);
});

test('an odp position can be updated', function () {
    $odp = Odp::factory()->create();

    $this->actingAs(User::factory()->create())
        ->patch(route('network.topology.odps.position', $odp), [
            'diagram_x' => 30,
            'diagram_y' => 40,
        ])
        ->assertOk();

    expect($odp->fresh()->diagram_x)->toBe(30.0);
    expect($odp->fresh()->diagram_y)->toBe(40.0);
});

test('a client position can be updated', function () {
    $sales = Sales::factory()->create();
    $package = Package::create(['name' => 'Paket Test', 'price' => 100000, 'is_active' => true]);
    $client = Client::create([
        'sales_id' => $sales->id,
        'package_id' => $package->id,
        'name' => 'Client Test',
        'status' => 'active',
        'billing_due_day' => 15,
        'joined_at' => now(),
    ]);

    $this->actingAs(User::factory()->create())
        ->patch(route('network.topology.clients.position', $client), [
            'diagram_x' => 50,
            'diagram_y' => 60,
        ])
        ->assertOk()
        ->assertJson(['success' => true]);

    expect($client->fresh()->diagram_x)->toBe(50.0);
    expect($client->fresh()->diagram_y)->toBe(60.0);
});

test('node position requires numeric coordinates', function () {
    $olt = Olt::factory()->create();

    $this->actingAs(User::factory()->create())
        ->patchJson(route('network.topology.olts.position', $olt), [
            'diagram_x' => 'not-a-number',
            'diagram_y' => 40,
        ])
        ->assertStatus(422)
        ->assertJsonValidationErrors('diagram_x');
});

test('all saved positions can be reset to the automatic layout', function () {
    $olt = Olt::factory()->create(['diagram_x' => 10, 'diagram_y' => 20]);
    $odc = Odc::factory()->create(['diagram_x' => 30, 'diagram_y' => 40]);
    $odp = Odp::factory()->create(['diagram_x' => 50, 'diagram_y' => 60]);

    $this->actingAs(User::factory()->create())
        ->deleteJson(route('network.topology.positions.reset'))
        ->assertOk()
        ->assertJson(['success' => true]);

    foreach ([$olt, $odc, $odp] as $node) {
        expect($node->fresh()->diagram_x)->toBeNull();
        expect($node->fresh()->diagram_y)->toBeNull();
    }
});

test('guests cannot reset node positions', function () {
    $this->deleteJson(route('network.topology.positions.reset'))->assertUnauthorized();
});
