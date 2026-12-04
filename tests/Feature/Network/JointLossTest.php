<?php

use App\Models\Odc;
use App\Models\Odp;
use App\Models\Olt;
use App\Models\OltPonPort;
use App\Models\User;
use App\Services\PonCalculator;
use App\Services\PonCascadeService;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Defaults from config/pon.php: 0.3 dB per connector, 0.1 dB per splice,
 * 2 connectors + 1 splice at every box entry (0.7 dB), 2 connectors on the
 * client drop (0.6 dB).
 */

beforeEach(function () {
    config([
        'pon.connector_loss_db' => 0.3,
        'pon.splice_loss_db' => 0.1,
        'pon.box_connector_count' => 2,
        'pon.box_splice_count' => 1,
        'pon.client_connector_count' => 2,
        'pon.client_splice_count' => 0,
        'pon.cable_loss_db_per_km' => 0.35,
    ]);

    $this->olt = Olt::factory()->create();
    OltPonPort::factory()->for($this->olt)->create(['pon_number' => 1, 'output_power_dbm' => 3.0]);
    $this->cascade = app(PonCascadeService::class);
});

function rootOdc(Olt $olt, array $splitters): Odc
{
    $odc = Odc::factory()->for($olt)->create([
        'pon_port' => 1,
        'splitter_ratio' => null,
        'splitter_plc' => null,
        'splitters' => $splitters,
    ]);
    app(PonCascadeService::class)->recalculateOdc($odc);

    return $odc->refresh();
}

test('connector and splice loss helpers use the configured values', function () {
    expect(PonCalculator::jointLossDb(2, 1))->toBe(0.7);
    expect(PonCalculator::jointLossDb(0, 0))->toBe(0.0);
    expect(PonCalculator::boxJointLossDb(null, null))->toBe(0.7);
    expect(PonCalculator::boxJointLossDb(4, 0))->toBe(1.2);
    expect(PonCalculator::clientJointLossDb())->toBe(0.6);
});

test('a box with only a splitter loses the splitter loss plus its entry connectors and splice', function () {
    $odc = rootOdc($this->olt, [['key' => 'A', 'ratio' => '1:4', 'from' => null]]);

    expect($odc->input_db)->toBe(2.3);
    expect($odc->output_db)->toBe(round(2.3 - 7.2, 2));
});

test('without joint losses a box only loses its splitter loss', function () {
    withoutJointLosses();

    $odc = rootOdc($this->olt, [['key' => 'A', 'ratio' => '1:4', 'from' => null]]);

    expect($odc->input_db)->toBe(3.0);
    expect($odc->output_db)->toBe(-4.2);
});

test('a child box subtracts feeder cable plus connectors and splice', function () {
    $odc = rootOdc($this->olt, [['key' => 'A', 'ratio' => '1:4', 'from' => null]]);
    $odp = Odp::factory()->for($odc)->create([
        'feeder_cable_m' => 1000,
        'splitters' => [['key' => 'A', 'ratio' => '1:8', 'from' => null]],
    ]);

    $this->cascade->recalculateOdpFromCurrentState($odp);
    $odp->refresh();

    // -4.9 (ODC output) - 0.35 (1 km cable) - 0.7 (2 connectors + 1 splice)
    expect($odp->input_db)->toBe(-5.95);
    expect($odp->output_db)->toBe(round(-5.95 - 10.5, 2));
});

test('a multi-level chain applies the entry loss at every box', function () {
    $odc = rootOdc($this->olt, [['key' => 'A', 'ratio' => '20:80', 'from' => null]]);

    expect($odc->input_db)->toBe(2.3);
    expect($odc->next_db)->toBe(round(2.3 - 1.47, 2));

    $first = Odp::factory()->for($odc)->create([
        'splitters' => [
            ['key' => 'A', 'ratio' => '1:2', 'from' => null],
            ['key' => 'B', 'ratio' => '1:8', 'from' => 'A.1'],
        ],
    ]);
    $second = Odp::factory()->for($odc)->create([
        'parent_odp_id' => $first->id,
        'feeder_cable_m' => 1000,
        'splitters' => [['key' => 'A', 'ratio' => '1:8', 'from' => null]],
    ]);

    $this->cascade->recalculateOdc($odc);
    $first->refresh();
    $second->refresh();

    expect($first->input_db)->toBe(0.13);
    expect($first->next_db)->toBe(-3.27);
    expect($first->output_db)->toBe(-13.77);

    expect($second->input_db)->toBe(-4.32);
    expect($second->output_db)->toBe(-14.82);
});

test('a box can override its connector and splice counts', function () {
    $odc = rootOdc($this->olt, [['key' => 'A', 'ratio' => '1:4', 'from' => null]]);

    $this->actingAs(User::factory()->create())
        ->postJson(route('network.odps.store'), [
            'odc_id' => $odc->id,
            'code' => 'ODP-JOINT',
            'name' => 'ODP Joint',
            'latitude' => -8.09,
            'longitude' => 112.16,
            'capacity_ports' => 8,
            'status' => 'active',
            'connector_count' => 4,
            'splice_count' => 0,
            'splitters' => [['key' => 'A', 'ratio' => '1:8', 'from' => null]],
        ])
        ->assertOk();

    $odp = Odp::where('code', 'ODP-JOINT')->firstOrFail();

    expect($odp->connector_count)->toBe(4);
    expect($odp->splice_count)->toBe(0);
    expect($odp->input_db)->toBe(round(-4.9 - 1.2, 2));
});

test('connector and splice counts are validated', function () {
    $odc = rootOdc($this->olt, [['key' => 'A', 'ratio' => '1:4', 'from' => null]]);

    $this->actingAs(User::factory()->create())
        ->postJson(route('network.odps.store'), [
            'odc_id' => $odc->id,
            'code' => 'ODP-BAD',
            'name' => 'ODP Bad',
            'latitude' => -8.09,
            'longitude' => 112.16,
            'capacity_ports' => 8,
            'status' => 'active',
            'connector_count' => 25,
            'splice_count' => -1,
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['connector_count', 'splice_count']);
});

test('the client drop subtracts cable plus its connectors', function () {
    $odc = rootOdc($this->olt, [['key' => 'A', 'ratio' => '1:4', 'from' => null]]);
    $odp = Odp::factory()->for($odc)->create([
        'splitters' => [['key' => 'A', 'ratio' => '1:8', 'from' => null]],
    ]);
    $this->cascade->recalculateOdpFromCurrentState($odp);
    $odp->refresh();

    $this->actingAs(User::factory()->create())
        ->post(route('network.odps.ports.store', $odp), [
            'port_number' => 1,
            'label' => 'Client A',
            'cable_brought_m' => 1100,
            'cable_remaining_m' => 100,
        ])
        ->assertRedirect();

    $port = $odp->ports()->firstOrFail();

    expect($port->cable_loss_db)->toBe(0.35);
    expect($port->final_power_db)->toBe(round($odp->output_db - 0.35 - 0.6, 2));
});

test('the client power breakdown names the splitter output each port draws from', function () {
    $odc = rootOdc($this->olt, [['key' => 'A', 'ratio' => '1:4', 'from' => null]]);
    $odp = Odp::factory()->for($odc)->create([
        'splitters' => [
            ['key' => 'A', 'ratio' => '20:80', 'from' => null],
            ['key' => 'B', 'ratio' => '1:4', 'from' => 'A.1'],
        ],
    ]);
    $this->cascade->recalculateOdpFromCurrentState($odp);
    $odp->refresh();

    $breakdown = $this->cascade->clientPower($odp, 3, 1000);
    $splitterB = collect($odp->splitter_powers)->firstWhere('key', 'B');
    $outputB3 = collect($splitterB['outputs'])->firstWhere('output', 'B.3');

    expect($breakdown['port_output'])->toBe('B.3')
        ->and($breakdown['base_power_db'])->toBe($outputB3['power'])
        ->and($breakdown['cable_loss_db'])->toBe(0.35)
        ->and($breakdown['joint_loss_db'])->toBe(0.6)
        ->and($breakdown['final_power_db'])->toBe(round($outputB3['power'] - 0.35 - 0.6, 2));
});

test('the topology page shares the joint loss settings with the frontend', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('network.topology'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('network/Topology')
            ->where('ponConfig.connectorLossDb', 0.3)
            ->where('ponConfig.spliceLossDb', 0.1)
            ->where('ponConfig.boxConnectorCount', 2)
            ->where('ponConfig.boxSpliceCount', 1)
            ->where('ponConfig.clientConnectorCount', 2)
            ->where('ponConfig.clientSpliceCount', 0)
        );
});
