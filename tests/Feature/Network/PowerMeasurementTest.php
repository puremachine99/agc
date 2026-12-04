<?php

use App\Models\Odc;
use App\Models\Odp;
use App\Models\OdpPort;
use App\Models\PowerMeasurement;
use App\Models\User;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->user = User::factory()->create(['name' => 'Teknisi Lapangan']);
});

test('a field reading can be recorded on an odp', function () {
    $odp = Odp::factory()->create();

    $this->actingAs($this->user)
        ->postJson(route('network.topology.odps.measurements.store', $odp), [
            'power_dbm' => -21.35,
            'wavelength_nm' => 1490,
            'measured_at' => '2026-11-20 09:30:00',
            'notes' => 'Diukur di port 1',
        ])
        ->assertCreated()
        ->assertJsonPath('measurement.power_dbm', -21.35)
        ->assertJsonPath('measurement.measured_by.name', 'Teknisi Lapangan');

    $measurement = $odp->measurements()->sole();

    expect($measurement->measurable_type)->toBe('odp');
    expect($measurement->wavelength_nm)->toBe(1490);
    expect($measurement->measured_at->toDateTimeString())->toBe('2026-11-20 09:30:00');
    expect($measurement->measured_by)->toBe($this->user->id);
});

test('a field reading can be recorded on an odc and on an odp port', function () {
    $odc = Odc::factory()->create();
    $port = OdpPort::create(['odp_id' => Odp::factory()->create()->id, 'port_number' => 1]);

    $this->actingAs($this->user)
        ->postJson(route('network.topology.odcs.measurements.store', $odc), ['power_dbm' => -12])
        ->assertCreated();

    $this->actingAs($this->user)
        ->postJson(route('network.topology.ports.measurements.store', $port), ['power_dbm' => -23.4])
        ->assertCreated();

    expect($odc->measurements()->sole()->measurable_type)->toBe('odc');
    expect($port->measurements()->sole()->measurable_type)->toBe('odp_port');
});

test('the measurement time defaults to now', function () {
    Carbon::setTestNow('2026-11-25 10:00:00');
    $odp = Odp::factory()->create();

    $this->actingAs($this->user)
        ->postJson(route('network.topology.odps.measurements.store', $odp), ['power_dbm' => -20])
        ->assertCreated();

    expect($odp->measurements()->sole()->measured_at->toDateTimeString())->toBe('2026-11-25 10:00:00');
});

test('a field reading is validated', function (array $payload, string $field) {
    $odp = Odp::factory()->create();

    $this->actingAs($this->user)
        ->postJson(route('network.topology.odps.measurements.store', $odp), $payload)
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field);
})->with([
    'missing power' => [[], 'power_dbm'],
    'power out of range' => [['power_dbm' => -90], 'power_dbm'],
    'unknown wavelength' => [['power_dbm' => -20, 'wavelength_nm' => 1000], 'wavelength_nm'],
    'measured in the future' => [['power_dbm' => -20, 'measured_at' => now()->addDay()->toDateTimeString()], 'measured_at'],
]);

test('guests cannot record field readings', function () {
    $odp = Odp::factory()->create();

    $this->postJson(route('network.topology.odps.measurements.store', $odp), ['power_dbm' => -20])
        ->assertUnauthorized();
});

test('a field reading can be deleted', function () {
    $measurement = PowerMeasurement::factory()->create();

    $this->actingAs($this->user)
        ->deleteJson(route('network.topology.measurements.destroy', $measurement))
        ->assertOk();

    expect(PowerMeasurement::count())->toBe(0);
});

test('readings are removed together with their odp and its ports', function () {
    $odp = Odp::factory()->create();
    $port = OdpPort::create(['odp_id' => $odp->id, 'port_number' => 1]);
    PowerMeasurement::factory()->for($odp, 'measurable')->create();
    PowerMeasurement::factory()->for($port, 'measurable')->create();
    $other = PowerMeasurement::factory()->create();

    $odp->delete();

    expect(PowerMeasurement::pluck('id')->all())->toBe([$other->id]);
});

test('the topology page includes the latest readings newest first', function () {
    $odp = Odp::factory()->create();
    PowerMeasurement::factory()->for($odp, 'measurable')->create(['power_dbm' => -20, 'measured_at' => now()->subDays(2)]);
    PowerMeasurement::factory()->for($odp, 'measurable')->create(['power_dbm' => -22, 'measured_at' => now()->subDay(), 'measured_by' => $this->user->id]);

    $this->actingAs($this->user)
        ->get(route('network.topology'))
        ->assertInertia(fn (Assert $page) => $page
            ->has('olts.0.odcs.0.odps.0.measurements', 2)
            ->where('olts.0.odcs.0.odps.0.measurements.0.power_dbm', -22)
            ->where('olts.0.odcs.0.odps.0.measurements.0.measured_by.name', 'Teknisi Lapangan')
            ->where('ponConfig.measurementToleranceDb', 2),
        );
});
