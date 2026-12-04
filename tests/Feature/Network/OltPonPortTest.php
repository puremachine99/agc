<?php

use App\Models\Odc;
use App\Models\Odp;
use App\Models\Olt;
use App\Models\OltPonPort;
use App\Models\User;
beforeEach(fn () => withoutJointLosses());

test('a pon port can be created and recalculates connected odcs', function () {
    $olt = Olt::factory()->create();
    $odc = Odc::factory()->for($olt)->create(['pon_port' => 3, 'splitter_ratio' => '1:4']);

    $this->actingAs(User::factory()->create())
        ->post(route('network.olts.pon-ports.store', $olt), [
            'pon_number' => 3,
            'output_power_dbm' => 9.0,
        ])
        ->assertRedirect();

    $this->assertDatabaseHas('olt_pon_ports', [
        'olt_id' => $olt->id,
        'pon_number' => 3,
        'output_power_dbm' => 9.0,
    ]);

    $odc->refresh();
    expect($odc->input_db)->toBe(9.0);
    expect($odc->output_db)->toBe(round(9.0 - 7.2, 2));
});

test('a pon port can be created via json', function () {
    $olt = Olt::factory()->create();

    $this->actingAs(User::factory()->create())
        ->postJson(route('network.olts.pon-ports.store', $olt), [
            'pon_number' => 1,
            'output_power_dbm' => 5.5,
        ])
        ->assertOk()
        ->assertJson(['success' => true]);

    $this->assertDatabaseHas('olt_pon_ports', ['olt_id' => $olt->id, 'pon_number' => 1]);
});

test('pon number must be unique per olt', function () {
    $olt = Olt::factory()->create();
    OltPonPort::factory()->for($olt)->create(['pon_number' => 2]);

    $this->actingAs(User::factory()->create())
        ->post(route('network.olts.pon-ports.store', $olt), [
            'pon_number' => 2,
            'output_power_dbm' => 8.0,
        ])
        ->assertSessionHasErrors('pon_number');
});

test('updating a pon port output power recalculates the whole cascade', function () {
    $olt = Olt::factory()->create();
    $ponPort = OltPonPort::factory()->for($olt)->create(['pon_number' => 4, 'output_power_dbm' => 9.0]);
    $odc = Odc::factory()->for($olt)->create([
        'pon_port' => 4,
        'splitter_ratio' => null,
        'splitter_plc' => '20:80',
    ]);
    $odp = Odp::factory()->for($odc)->create(['splitter_ratio' => '1:4', 'splitter_plc' => null]);

    $this->actingAs(User::factory()->create())
        ->patch(route('network.olts.pon-ports.update', [$olt, $ponPort]), [
            'pon_number' => 4,
            'output_power_dbm' => 12.0,
        ])
        ->assertRedirect();

    $odc->refresh();
    $odp->refresh();

    expect($odc->input_db)->toBe(12.0);
    expect($odp->input_db)->toBe($odc->next_db);
    expect($odp->output_db)->toBe(round($odc->next_db - 7.2, 2));
});

test('a pon port can be deleted', function () {
    $olt = Olt::factory()->create();
    $ponPort = OltPonPort::factory()->for($olt)->create();

    $this->actingAs(User::factory()->create())
        ->delete(route('network.olts.pon-ports.destroy', [$olt, $ponPort]))
        ->assertRedirect();

    $this->assertDatabaseMissing('olt_pon_ports', ['id' => $ponPort->id]);
});
