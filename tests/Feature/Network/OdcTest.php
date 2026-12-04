<?php

use App\Models\Odc;
use App\Models\Olt;
use App\Models\OltPonPort;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
beforeEach(fn () => withoutJointLosses());

test('guests cannot access odc index', function () {
    $this->get(route('network.odcs.index'))->assertRedirect(route('login'));
});

test('odc index renders with data and olt options', function () {
    Odc::factory()->count(2)->create();

    $this->actingAs(User::factory()->create())
        ->get(route('network.odcs.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('network/odcs/Index')
            ->has('odcs', 2)
            ->has('olts', 2),
        );
});

test('an odc can be created', function () {
    $olt = Olt::factory()->create();

    $this->actingAs(User::factory()->create())
        ->post(route('network.odcs.store'), [
            'olt_id' => $olt->id,
            'code' => 'ODC-001',
            'name' => 'ODC Merdeka',
            'latitude' => -6.2088,
            'longitude' => 106.8456,
            'capacity_ports' => 16,
            'status' => 'active',
        ])
        ->assertRedirect(route('network.odcs.index'));

    $this->assertDatabaseHas('odcs', ['code' => 'ODC-001', 'olt_id' => $olt->id]);
});

test('an odc requires a valid olt', function () {
    $this->actingAs(User::factory()->create())
        ->post(route('network.odcs.store'), [
            'olt_id' => 9999,
            'code' => 'ODC-001',
            'name' => 'ODC Merdeka',
            'latitude' => -6.2088,
            'longitude' => 106.8456,
            'capacity_ports' => 16,
            'status' => 'active',
        ])
        ->assertSessionHasErrors('olt_id');
});

test('an odc can be updated', function () {
    $odc = Odc::factory()->create();
    $newOlt = Olt::factory()->create();

    $this->actingAs(User::factory()->create())
        ->put(route('network.odcs.update', $odc), [
            'olt_id' => $newOlt->id,
            'code' => $odc->code,
            'name' => 'ODC Baru',
            'latitude' => -6.2,
            'longitude' => 106.8,
            'capacity_ports' => 24,
            'status' => 'inactive',
        ])
        ->assertRedirect(route('network.odcs.index'));

    expect($odc->fresh()->olt_id)->toBe($newOlt->id);
    expect($odc->fresh()->capacity_ports)->toBe(24);
});

test('an odc can be deleted', function () {
    $odc = Odc::factory()->create();

    $this->actingAs(User::factory()->create())
        ->delete(route('network.odcs.destroy', $odc))
        ->assertRedirect(route('network.odcs.index'));

    $this->assertDatabaseMissing('odcs', ['id' => $odc->id]);
});

test('an odc with odps cannot be deleted', function () {
    $odc = Odc::factory()->hasOdps(1)->create();

    $this->actingAs(User::factory()->create())
        ->delete(route('network.odcs.destroy', $odc))
        ->assertRedirect(route('network.odcs.index'));

    $this->assertDatabaseHas('odcs', ['id' => $odc->id]);
});

test('an odc can be created via json with pon details for the topology test canvas', function () {
    $olt = Olt::factory()->create();

    $this->actingAs(User::factory()->create())
        ->postJson(route('network.odcs.store'), [
            'olt_id' => $olt->id,
            'code' => 'ODC-JSON',
            'name' => 'ODC Json',
            'latitude' => -8.0954,
            'longitude' => 112.1609,
            'capacity_ports' => 4,
            'pon_port' => 3,
            'splitter_ratio' => '1:4',
            'splitter_plc' => '20:80',
            'status' => 'active',
        ])
        ->assertOk()
        ->assertJson(['success' => true]);

    $this->assertDatabaseHas('odcs', [
        'code' => 'ODC-JSON',
        'pon_port' => 3,
        'splitter_ratio' => '1:4',
        'splitter_plc' => '20:80',
    ]);
});

test('an odc rejects an out-of-list splitter ratio', function () {
    $olt = Olt::factory()->create();

    $this->actingAs(User::factory()->create())
        ->post(route('network.odcs.store'), [
            'olt_id' => $olt->id,
            'code' => 'ODC-BAD',
            'name' => 'ODC Bad',
            'latitude' => -6.2088,
            'longitude' => 106.8456,
            'capacity_ports' => 8,
            'splitter_ratio' => '1:3',
            'status' => 'active',
        ])
        ->assertSessionHasErrors('splitter_ratio');
});

test('an odc can be created as a cascaded child of another odc', function () {
    $olt = Olt::factory()->create();
    OltPonPort::factory()->for($olt)->create(['pon_number' => 1, 'output_power_dbm' => 5.0]);

    $parent = Odc::factory()->for($olt)->create([
        'pon_port' => 1,
        'splitter_ratio' => null,
        'splitter_plc' => '20:80',
    ]);

    app(\App\Services\PonCascadeService::class)->recalculateOdc($parent);
    $parent->refresh();

    $this->actingAs(User::factory()->create())
        ->postJson(route('network.odcs.store'), [
            'olt_id' => $olt->id,
            'parent_odc_id' => $parent->id,
            'code' => 'ODC-CHILD',
            'name' => 'ODC Anak',
            'latitude' => -6.2088,
            'longitude' => 106.8456,
            'capacity_ports' => 8,
            'splitter_ratio' => '1:4',
            'status' => 'active',
        ])
        ->assertOk()
        ->assertJson(['success' => true]);

    $child = Odc::where('code', 'ODC-CHILD')->firstOrFail();
    $parent->refresh();

    expect($child->parent_odc_id)->toBe($parent->id);
    expect($child->input_db)->toBe($parent->next_db);
    expect($child->output_db)->not->toBeNull();
});

test('an odc with child odcs cannot be deleted', function () {
    $parent = Odc::factory()->create();
    Odc::factory()->create(['parent_odc_id' => $parent->id, 'olt_id' => $parent->olt_id]);

    $this->actingAs(User::factory()->create())
        ->delete(route('network.odcs.destroy', $parent))
        ->assertRedirect(route('network.odcs.index'));

    $this->assertDatabaseHas('odcs', ['id' => $parent->id]);
});

test('an odc automatically derives its input power from the linked pon port', function () {
    $olt = Olt::factory()->create();
    OltPonPort::factory()->for($olt)->create(['pon_number' => 5, 'output_power_dbm' => 8.0]);

    $this->actingAs(User::factory()->create())
        ->post(route('network.odcs.store'), [
            'olt_id' => $olt->id,
            'code' => 'ODC-AUTO',
            'name' => 'ODC Auto',
            'latitude' => -6.2088,
            'longitude' => 106.8456,
            'capacity_ports' => 8,
            'pon_port' => 5,
            'splitter_ratio' => '1:4',
            'status' => 'active',
        ])
        ->assertRedirect(route('network.odcs.index'));

    $odc = Odc::where('code', 'ODC-AUTO')->firstOrFail();

    expect($odc->input_db)->toBe(8.0);
    expect($odc->output_db)->toBe(round(8.0 - 7.2, 2));
});
