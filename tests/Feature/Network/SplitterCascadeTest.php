<?php

use App\Models\Odc;
use App\Models\Odp;
use App\Models\Olt;
use App\Models\OltPonPort;
use App\Models\User;
use App\Services\PonCascadeService;

function odpPayload(Odc $odc, array $overrides = []): array
{
    return [
        'odc_id' => $odc->id,
        'code' => 'ODP-'.fake()->unique()->numerify('####'),
        'name' => 'ODP Test',
        'latitude' => -8.09,
        'longitude' => 112.16,
        'capacity_ports' => 8,
        'status' => 'active',
        ...$overrides,
    ];
}

beforeEach(function () {
    withoutJointLosses();

    $this->olt = Olt::factory()->create();
    OltPonPort::factory()->for($this->olt)->create(['pon_number' => 1, 'output_power_dbm' => 3.0]);
    $this->odc = Odc::factory()->for($this->olt)->create([
        'pon_port' => 1,
        'splitter_ratio' => '1:4',
        'splitter_plc' => null,
    ]);
    app(PonCascadeService::class)->recalculateOdc($this->odc);
    $this->user = User::factory()->create();
});

test('an odp can be saved with a multi-stage splitter chain from the topology canvas', function () {
    $this->actingAs($this->user)
        ->postJson(route('network.odps.store'), odpPayload($this->odc, [
            'code' => 'ODP-CHAIN',
            'splitters' => [
                ['key' => 'A', 'ratio' => '1:2', 'from' => null],
                ['key' => 'B', 'ratio' => '1:4', 'from' => 'A.1'],
            ],
        ]))
        ->assertOk();

    $odp = Odp::where('code', 'ODP-CHAIN')->firstOrFail();

    expect($odp->input_db)->toBe(-4.2);
    expect($odp->output_db)->toBe(round(-4.2 - 3.4 - 7.2, 2));
    expect($odp->next_db)->toBe(round(-4.2 - 3.4, 2));
    expect($odp->capacity_ports)->toBe(4);
    expect($odp->splitter_ratio)->toBe('1:2');
    expect($odp->splitter_powers)->toHaveCount(2);
});

test('an invalid splitter chain is rejected', function () {
    $this->actingAs($this->user)
        ->postJson(route('network.odps.store'), odpPayload($this->odc, [
            'splitters' => [['key' => 'A', 'ratio' => '1:2', 'from' => 'Z.1']],
        ]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('splitters');
});

test('a child odp patched into a specific parent output takes that output power minus feeder cable', function () {
    $parent = Odp::factory()->create([
        'odc_id' => $this->odc->id,
        'splitters' => [
            ['key' => 'A', 'ratio' => '1:2', 'from' => null],
            ['key' => 'B', 'ratio' => '1:8', 'from' => 'A.1'],
        ],
    ]);
    $child = Odp::factory()->create([
        'odc_id' => $this->odc->id,
        'parent_odp_id' => $parent->id,
        'feed_output' => 'B.8',
        'feeder_cable_m' => 1000,
        'splitters' => [['key' => 'A', 'ratio' => '1:4', 'from' => null]],
    ]);

    app(PonCascadeService::class)->recalculateOdc($this->odc);

    $parentB8 = round(-4.2 - 3.4 - 10.5, 2);
    expect($child->fresh()->input_db)->toBe(round($parentB8 - 0.35, 2));
});

test('a child odp without a chosen output follows the parent next odp leg', function () {
    $parent = Odp::factory()->create([
        'odc_id' => $this->odc->id,
        'splitters' => [
            ['key' => 'A', 'ratio' => '20:80', 'from' => null],
            ['key' => 'B', 'ratio' => '1:8', 'from' => 'A.1'],
        ],
    ]);
    $child = Odp::factory()->create(['odc_id' => $this->odc->id, 'parent_odp_id' => $parent->id]);

    app(PonCascadeService::class)->recalculateOdc($this->odc);

    expect($child->fresh()->input_db)->toBe($parent->fresh()->next_db);
});

test('each client port takes the power of its own splitter output', function () {
    $odp = Odp::factory()->create([
        'odc_id' => $this->odc->id,
        'splitters' => [
            ['key' => 'A', 'ratio' => '20:80', 'from' => null],
            ['key' => 'B', 'ratio' => '1:2', 'from' => 'A.2'],
            ['key' => 'C', 'ratio' => '1:4', 'from' => 'A.1'],
        ],
    ]);
    $odp->ports()->create(['port_number' => 1]);
    $odp->ports()->create(['port_number' => 3]);

    app(PonCascadeService::class)->recalculateOdc($this->odc);

    $odp->refresh();
    $ports = $odp->ports()->orderBy('port_number')->get();

    $tapLarge = round(-4.2 - 1.47, 2);
    $tapSmall = round(-4.2 - 7.49, 2);

    // Client outputs in order: B.1, B.2, C.1..C.4 → port 1 = B.1, port 3 = C.1
    expect($odp->capacity_ports)->toBe(6);
    expect($ports[0]->final_power_db)->toBe(round($tapLarge - 3.4, 2));
    expect($ports[1]->final_power_db)->toBe(round($tapSmall - 7.2, 2));
});

test('editing the legacy splitter fields from the list page rebuilds the chain', function () {
    $odp = Odp::factory()->create([
        'odc_id' => $this->odc->id,
        'splitters' => [['key' => 'A', 'ratio' => '1:2', 'from' => null], ['key' => 'B', 'ratio' => '1:4', 'from' => 'A.1']],
    ]);

    $this->actingAs($this->user)
        ->put(route('network.odps.update', $odp), odpPayload($this->odc, [
            'code' => $odp->code,
            'splitter_ratio' => '1:2',
        ]))
        ->assertRedirect();

    expect($odp->fresh()->splitters)->toHaveCount(2);

    $this->actingAs($this->user)
        ->put(route('network.odps.update', $odp), odpPayload($this->odc, [
            'code' => $odp->code,
            'splitter_ratio' => '1:8',
        ]))
        ->assertRedirect();

    expect($odp->fresh()->splitters)->toBe([['key' => 'A', 'ratio' => '1:8', 'from' => null]]);
});

test('every one-click preset from the topology form is a valid splitter chain', function (array $splitters, int $clientPorts) {
    $this->actingAs($this->user)
        ->postJson(route('network.odps.store'), odpPayload($this->odc, [
            'code' => 'ODP-PRESET',
            'splitters' => $splitters,
            'capacity_ports' => $clientPorts,
        ]))
        ->assertOk();

    expect(Odp::where('code', 'ODP-PRESET')->firstOrFail()->capacity_ports)->toBe($clientPorts);
})->with([
    'ODP 1:8' => [[['key' => 'A', 'ratio' => '1:8', 'from' => null]], 8],
    'ODP 1:16' => [[['key' => 'A', 'ratio' => '1:16', 'from' => null]], 16],
    'ODC 1:4 → 1:8' => [[
        ['key' => 'A', 'ratio' => '1:4', 'from' => null],
        ['key' => 'B', 'ratio' => '1:8', 'from' => 'A.1'],
        ['key' => 'C', 'ratio' => '1:8', 'from' => 'A.2'],
        ['key' => 'D', 'ratio' => '1:8', 'from' => 'A.3'],
        ['key' => 'E', 'ratio' => '1:8', 'from' => 'A.4'],
    ], 32],
    'Tap 20:80 → 1:8' => [[
        ['key' => 'A', 'ratio' => '20:80', 'from' => null],
        ['key' => 'B', 'ratio' => '1:8', 'from' => 'A.1'],
    ], 8],
]);

test('a feeder output already used by another odp cannot be reused', function () {
    $parent = Odp::factory()->create([
        'odc_id' => $this->odc->id,
        'splitters' => [['key' => 'A', 'ratio' => '1:8', 'from' => null]],
    ]);
    Odp::factory()->create([
        'odc_id' => $this->odc->id,
        'parent_odp_id' => $parent->id,
        'code' => 'ODP-TAKEN',
        'feed_output' => 'A.2',
    ]);

    $this->actingAs($this->user)
        ->postJson(route('network.odps.store'), odpPayload($this->odc, [
            'parent_odp_id' => $parent->id,
            'feed_output' => 'A.2',
        ]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['feed_output' => 'ODP-TAKEN']);

    $this->actingAs($this->user)
        ->postJson(route('network.odps.store'), odpPayload($this->odc, [
            'parent_odp_id' => $parent->id,
            'feed_output' => 'A.3',
        ]))
        ->assertOk();
});

test('an odp keeps its own feeder output when edited', function () {
    $odp = Odp::factory()->create([
        'odc_id' => $this->odc->id,
        'feed_output' => 'A.1',
    ]);

    $this->actingAs($this->user)
        ->putJson(route('network.odps.update', $odp), odpPayload($this->odc, [
            'code' => $odp->code,
            'feed_output' => 'A.1',
        ]))
        ->assertOk();
});

test('an odc output used by a cascaded odc cannot be taken by an odp', function () {
    Odc::factory()->for($this->olt)->create([
        'parent_odc_id' => $this->odc->id,
        'code' => 'ODC-CHILD',
        'feed_output' => 'A.1',
    ]);

    $this->actingAs($this->user)
        ->postJson(route('network.odps.store'), odpPayload($this->odc, ['feed_output' => 'A.1']))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['feed_output' => 'ODC-CHILD']);
});
