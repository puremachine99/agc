<?php

use App\Models\Odc;
use App\Models\Odp;
use App\Models\Olt;
use App\Models\OltPonPort;
use App\Models\User;
use App\Services\PonCascadeService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
beforeEach(fn () => withoutJointLosses());

test('a client connection can be created on an odp port', function () {
    $odp = Odp::factory()->create();

    $this->actingAs(User::factory()->create())
        ->post(route('network.odps.ports.store', $odp), [
            'port_number' => 1,
            'label' => 'Budi',
            'client_address' => 'Jl. Melati No. 3',
            'latitude' => -8.0954,
            'longitude' => 112.1609,
            'cable_brought_m' => 100,
            'cable_remaining_m' => 40,
            'splice_notes' => 'Ada 1 sambungan di tiang no. 5',
        ])
        ->assertRedirect();

    $this->assertDatabaseHas('odp_ports', [
        'odp_id' => $odp->id,
        'port_number' => 1,
        'label' => 'Budi',
        'client_address' => 'Jl. Melati No. 3',
        'cable_brought_m' => 100,
        'cable_remaining_m' => 40,
        'cable_used_m' => 60,
    ]);
});

test('cable usage automatically becomes additional attenuation on the client power', function () {
    $olt = Olt::factory()->create();
    OltPonPort::factory()->for($olt)->create(['pon_number' => 1, 'output_power_dbm' => 9.0]);
    $odc = Odc::factory()->for($olt)->create(['pon_port' => 1, 'splitter_ratio' => null, 'splitter_plc' => '20:80']);
    app(PonCascadeService::class)->recalculateOdc($odc);
    $odc->refresh();
    $odp = Odp::factory()->for($odc)->create(['splitter_ratio' => null, 'splitter_plc' => null]);
    app(PonCascadeService::class)->recalculateOdpFromCurrentState($odp);
    $odp->refresh();

    $this->actingAs(User::factory()->create())
        ->post(route('network.odps.ports.store', $odp), [
            'port_number' => 1,
            'label' => 'Client A',
            'cable_brought_m' => 150,
            'cable_remaining_m' => 100,
        ])
        ->assertRedirect();

    $port = $odp->ports()->firstOrFail();

    // 50m used -> 0.05km * 0.35 dB/km = 0.0175 -> rounded 0.02
    expect($port->cable_used_m)->toBe(50.0);
    expect($port->cable_loss_db)->toBe(round(0.05 * 0.35, 2));
    expect($port->final_power_db)->toBe(round($odp->output_db - $port->cable_loss_db, 2));
});

test('cable_remaining_m cannot exceed cable_brought_m', function () {
    $odp = Odp::factory()->create();

    $this->actingAs(User::factory()->create())
        ->post(route('network.odps.ports.store', $odp), [
            'port_number' => 1,
            'cable_brought_m' => 50,
            'cable_remaining_m' => 80,
        ])
        ->assertSessionHasErrors('cable_remaining_m');
});

test('port number must be unique per odp', function () {
    $odp = Odp::factory()->create();
    $odp->ports()->create(['port_number' => 2]);

    $this->actingAs(User::factory()->create())
        ->post(route('network.odps.ports.store', $odp), ['port_number' => 2])
        ->assertSessionHasErrors('port_number');
});

test('a client connection can be created via json', function () {
    $odp = Odp::factory()->create();

    $this->actingAs(User::factory()->create())
        ->postJson(route('network.odps.ports.store', $odp), [
            'port_number' => 1,
            'label' => 'Client Json',
        ])
        ->assertOk()
        ->assertJson(['success' => true]);
});

test('uploading a connection photo stores it on the google disk and saves the link', function () {
    Storage::fake('google');

    $odp = Odp::factory()->create();

    $this->actingAs(User::factory()->create())
        ->post(route('network.odps.ports.store', $odp), [
            'port_number' => 1,
            'label' => 'Client Foto',
            'foto' => UploadedFile::fake()->image('instalasi.jpg'),
        ])
        ->assertRedirect();

    $port = $odp->ports()->firstOrFail();

    expect($port->foto_link)->not->toBeNull();
});

test('a client connection can be updated with method-spoofed multipart request', function () {
    $odp = Odp::factory()->create();
    $port = $odp->ports()->create(['port_number' => 1, 'label' => 'Lama']);

    $this->actingAs(User::factory()->create())
        ->post(route('network.odps.ports.update', [$odp, $port]), [
            '_method' => 'PUT',
            'port_number' => 1,
            'label' => 'Baru',
            'cable_brought_m' => 80,
            'cable_remaining_m' => 20,
        ])
        ->assertRedirect();

    $port->refresh();
    expect($port->label)->toBe('Baru');
    expect($port->cable_used_m)->toBe(60.0);
});

test('a client connection can be deleted', function () {
    $odp = Odp::factory()->create();
    $port = $odp->ports()->create(['port_number' => 1]);

    $this->actingAs(User::factory()->create())
        ->delete(route('network.odps.ports.destroy', [$odp, $port]))
        ->assertRedirect();

    $this->assertDatabaseMissing('odp_ports', ['id' => $port->id]);
});
