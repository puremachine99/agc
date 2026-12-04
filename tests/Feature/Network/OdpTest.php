<?php

use App\Models\Odc;
use App\Models\Odp;
use App\Models\Olt;
use App\Models\OltPonPort;
use App\Models\User;
use App\Services\PonCascadeService;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
beforeEach(fn () => withoutJointLosses());

test('guests cannot access odp index', function () {
    $this->get(route('network.odps.index'))->assertRedirect(route('login'));
});

test('odp index renders with data and odc options', function () {
    Odp::factory()->count(2)->create();

    $this->actingAs(User::factory()->create())
        ->get(route('network.odps.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('network/odps/Index')
            ->has('odps', 2)
            ->has('odcs', 2),
        );
});

test('an odp can be created', function () {
    $odc = Odc::factory()->create();

    $this->actingAs(User::factory()->create())
        ->post(route('network.odps.store'), [
            'odc_id' => $odc->id,
            'code' => 'ODP-001',
            'name' => 'ODP Merdeka',
            'latitude' => -6.2088,
            'longitude' => 106.8456,
            'capacity_ports' => 8,
            'status' => 'active',
        ])
        ->assertRedirect(route('network.odps.index'));

    $this->assertDatabaseHas('odps', ['code' => 'ODP-001', 'odc_id' => $odc->id]);
});

test('an odp requires a valid odc', function () {
    $this->actingAs(User::factory()->create())
        ->post(route('network.odps.store'), [
            'odc_id' => 9999,
            'code' => 'ODP-001',
            'name' => 'ODP Merdeka',
            'latitude' => -6.2088,
            'longitude' => 106.8456,
            'capacity_ports' => 8,
            'status' => 'active',
        ])
        ->assertSessionHasErrors('odc_id');
});

test('an odp can be updated', function () {
    $odp = Odp::factory()->create();
    $newOdc = Odc::factory()->create();

    $this->actingAs(User::factory()->create())
        ->put(route('network.odps.update', $odp), [
            'odc_id' => $newOdc->id,
            'code' => $odp->code,
            'name' => 'ODP Baru',
            'latitude' => -6.2,
            'longitude' => 106.8,
            'capacity_ports' => 4,
            'status' => 'inactive',
        ])
        ->assertRedirect(route('network.odps.index'));

    expect($odp->fresh()->odc_id)->toBe($newOdc->id);
    expect($odp->fresh()->capacity_ports)->toBe(4);
});

test('an odp can be deleted', function () {
    $odp = Odp::factory()->create();

    $this->actingAs(User::factory()->create())
        ->delete(route('network.odps.destroy', $odp))
        ->assertRedirect(route('network.odps.index'));

    $this->assertDatabaseMissing('odps', ['id' => $odp->id]);
});

test('an odp with clients cannot be deleted', function () {
    $odp = Odp::factory()->create();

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
        'name' => 'Client Test',
        'status' => 'active',
        'joined_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->actingAs(User::factory()->create())
        ->delete(route('network.odps.destroy', $odp))
        ->assertRedirect(route('network.odps.index'));

    $this->assertDatabaseHas('odps', ['id' => $odp->id]);
});

test('an odp can cascade from another odp via json for the topology test canvas', function () {
    $parentOdp = Odp::factory()->create();

    $this->actingAs(User::factory()->create())
        ->postJson(route('network.odps.store'), [
            'odc_id' => $parentOdp->odc_id,
            'parent_odp_id' => $parentOdp->id,
            'code' => 'ODP-CASCADE',
            'name' => 'ODP Cascade',
            'latitude' => -8.0954,
            'longitude' => 112.1609,
            'capacity_ports' => 4,
            'splitter_ratio' => '1:4',
            'splitter_plc' => '25:75',
            'status' => 'active',
        ])
        ->assertOk()
        ->assertJson(['success' => true]);

    $this->assertDatabaseHas('odps', [
        'code' => 'ODP-CASCADE',
        'parent_odp_id' => $parentOdp->id,
        'splitter_plc' => '25:75',
    ]);
});

test('an odp automatically inherits input power cascaded from its odc', function () {
    $olt = Olt::factory()->create();
    OltPonPort::factory()->for($olt)->create(['pon_number' => 7, 'output_power_dbm' => 10.0]);
    $odc = Odc::factory()->for($olt)->create([
        'pon_port' => 7,
        'splitter_ratio' => null,
        'splitter_plc' => '20:80',
    ]);
    app(PonCascadeService::class)->recalculateOdc($odc);
    $odc->refresh();

    $this->actingAs(User::factory()->create())
        ->post(route('network.odps.store'), [
            'odc_id' => $odc->id,
            'code' => 'ODP-CHILD',
            'name' => 'ODP Child',
            'latitude' => -6.2088,
            'longitude' => 106.8456,
            'capacity_ports' => 8,
            'splitter_ratio' => '1:8',
            'status' => 'active',
        ])
        ->assertRedirect(route('network.odps.index'));

    $odc->refresh();
    $odp = Odp::where('code', 'ODP-CHILD')->firstOrFail();

    expect($odp->input_db)->toBe($odc->next_db);
    expect($odp->output_db)->toBe(round($odc->next_db - 10.5, 2));
});

test('an odp under an odc without a tap coupler is fed from the odc splitter output', function () {
    $olt = Olt::factory()->create();
    OltPonPort::factory()->for($olt)->create(['pon_number' => 2, 'output_power_dbm' => 3.0]);
    $odc = Odc::factory()->for($olt)->create([
        'pon_port' => 2,
        'splitter_ratio' => '1:4',
        'splitter_plc' => null,
    ]);
    $odp = Odp::factory()->create([
        'odc_id' => $odc->id,
        'parent_odp_id' => null,
        'splitter_ratio' => '1:8',
        'splitter_plc' => '20:80',
    ]);
    $childOdp = Odp::factory()->create([
        'odc_id' => $odc->id,
        'parent_odp_id' => $odp->id,
        'splitter_ratio' => '1:4',
        'splitter_plc' => null,
    ]);
    $grandchildOdp = Odp::factory()->create([
        'odc_id' => $odc->id,
        'parent_odp_id' => $childOdp->id,
        'splitter_ratio' => null,
        'splitter_plc' => null,
    ]);

    app(PonCascadeService::class)->recalculateOlt($olt->id);

    expect($odc->fresh()->output_db)->toBe(-4.2);
    expect($odc->fresh()->next_db)->toBeNull();

    $odp->refresh();
    expect($odp->input_db)->toBe(-4.2);
    expect($odp->output_db)->toBe(round(-4.2 - 7.49 - 10.5, 2));
    expect($odp->next_db)->toBe(round(-4.2 - 1.47, 2));

    $childOdp->refresh();
    expect($childOdp->input_db)->toBe($odp->next_db);
    expect($childOdp->next_db)->toBeNull();

    expect($grandchildOdp->fresh()->input_db)->toBe($childOdp->output_db);
});

test('an odp cannot be its own cascade parent', function () {
    $odp = Odp::factory()->create();

    $this->actingAs(User::factory()->create())
        ->putJson(route('network.odps.update', $odp), [
            'odc_id' => $odp->odc_id,
            'parent_odp_id' => $odp->id,
            'code' => $odp->code,
            'name' => $odp->name,
            'latitude' => $odp->latitude,
            'longitude' => $odp->longitude,
            'capacity_ports' => $odp->capacity_ports,
            'status' => 'active',
        ])
        ->assertStatus(422)
        ->assertJsonValidationErrors('parent_odp_id');
});
