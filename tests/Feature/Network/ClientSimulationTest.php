<?php

use App\Models\Odc;
use App\Models\Odp;
use App\Models\OdpPort;
use App\Models\Olt;
use App\Models\OltPonPort;
use App\Models\PowerMeasurement;
use App\Models\User;
use App\Services\PonCascadeService;

/*
 * OLT Pon 1 at +3 dBm → ODC 1:4 (7.2 dB) → ODP 1:8 (10.5 dB), no joint
 * losses, 0.35 dB/km drop cable.
 */
beforeEach(function () {
    withoutJointLosses();
    config([
        'pon.cable_loss_db_per_km' => 0.35,
        'pon.power_thresholds' => ['good_min_dbm' => -24, 'warning_min_dbm' => -27, 'overload_max_dbm' => -8],
    ]);

    $olt = Olt::factory()->create();
    OltPonPort::factory()->for($olt)->create(['pon_number' => 1, 'output_power_dbm' => 3.0]);
    $odc = Odc::factory()->for($olt)->create([
        'pon_port' => 1,
        'splitter_ratio' => null,
        'splitter_plc' => null,
        'splitters' => [['key' => 'A', 'ratio' => '1:4', 'from' => null]],
    ]);
    $this->odp = Odp::factory()->create([
        'odc_id' => $odc->id,
        'splitter_ratio' => null,
        'splitter_plc' => null,
        'splitters' => [['key' => 'A', 'ratio' => '1:8', 'from' => null]],
    ]);
    app(PonCascadeService::class)->recalculateOdc($odc);
    $this->user = User::factory()->create();
});

test('simulating a client on a free port estimates the power at the ont without saving', function () {
    $this->actingAs($this->user)
        ->getJson(route('network.topology.odps.simulate-client', [
            'odp' => $this->odp,
            'port_number' => 3,
            'cable_m' => 2000,
        ]))
        ->assertOk()
        ->assertJson([
            'port_number' => 3,
            'occupied' => false,
            'port_output' => 'A.3',
            'base_power_db' => round(3 - 7.2 - 10.5, 2),
            'cable_loss_db' => 0.7,
            'joint_loss_db' => 0,
            'final_power_db' => round(3 - 7.2 - 10.5 - 0.7, 2),
            'status' => 'good',
        ]);

    expect(OdpPort::count())->toBe(0);
    expect(PowerMeasurement::count())->toBe(0);
});

test('a simulation matches what is stored once the client is really connected', function () {
    $response = $this->actingAs($this->user)
        ->getJson(route('network.topology.odps.simulate-client', [
            'odp' => $this->odp,
            'port_number' => 2,
            'cable_m' => 150,
        ]))
        ->json();

    $port = OdpPort::create([
        'odp_id' => $this->odp->id,
        'port_number' => 2,
        'cable_brought_m' => 200,
        'cable_remaining_m' => 50,
    ]);
    app(PonCascadeService::class)->recalculatePort($port);

    expect($port->fresh()->final_power_db)->toBe($response['final_power_db']);
});

test('the simulated power is classified and a used port is flagged as occupied', function () {
    config(['pon.power_thresholds.good_min_dbm' => -20]);
    OdpPort::create(['odp_id' => $this->odp->id, 'port_number' => 1]);

    $this->actingAs($this->user)
        ->getJson(route('network.topology.odps.simulate-client', [
            'odp' => $this->odp,
            'port_number' => 1,
            'cable_m' => 20000,
        ]))
        ->assertOk()
        ->assertJson(['occupied' => true, 'final_power_db' => round(3 - 7.2 - 10.5 - 7, 2), 'status' => 'warning']);
});

test('the simulation requires a port number', function () {
    $this->actingAs($this->user)
        ->getJson(route('network.topology.odps.simulate-client', ['odp' => $this->odp]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('port_number');
});

test('guests cannot run the simulation', function () {
    $this->getJson(route('network.topology.odps.simulate-client', ['odp' => $this->odp, 'port_number' => 1]))
        ->assertUnauthorized();
});
