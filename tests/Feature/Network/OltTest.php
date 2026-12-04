<?php

use App\Models\Odc;
use App\Models\Olt;
use App\Models\OltPonPort;
use App\Models\User;
use App\Services\PonCascadeService;
use Inertia\Testing\AssertableInertia as Assert;

test('guests cannot access olt index', function () {
    $this->get(route('network.olts.index'))->assertRedirect(route('login'));
});

test('olt index renders with data', function () {
    Olt::factory()->count(3)->create();

    $this->actingAs(User::factory()->create())
        ->get(route('network.olts.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('network/olts/Index')
            ->has('olts', 3),
        );
});

test('an olt can be created', function () {
    $this->actingAs(User::factory()->create())
        ->post(route('network.olts.store'), [
            'code' => 'OLT-001',
            'name' => 'OLT Pusat',
            'latitude' => -6.2088,
            'longitude' => 106.8456,
            'address' => 'Jl. Merdeka No. 1',
            'notes' => 'Perlu ganti modul SFP bulan depan.',
            'status' => 'active',
        ])
        ->assertRedirect(route('network.olts.index'));

    $this->assertDatabaseHas('olts', [
        'code' => 'OLT-001',
        'name' => 'OLT Pusat',
        'notes' => 'Perlu ganti modul SFP bulan depan.',
    ]);
});

test('olt code must be unique', function () {
    Olt::factory()->create(['code' => 'OLT-001']);

    $this->actingAs(User::factory()->create())
        ->post(route('network.olts.store'), [
            'code' => 'OLT-001',
            'name' => 'OLT Lain',
            'latitude' => -6.2088,
            'longitude' => 106.8456,
            'status' => 'active',
        ])
        ->assertSessionHasErrors('code');
});

test('an olt can be updated', function () {
    $olt = Olt::factory()->create();

    $this->actingAs(User::factory()->create())
        ->put(route('network.olts.update', $olt), [
            'code' => $olt->code,
            'name' => 'OLT Baru',
            'latitude' => -6.2,
            'longitude' => 106.8,
            'status' => 'inactive',
        ])
        ->assertRedirect(route('network.olts.index'));

    expect($olt->fresh()->name)->toBe('OLT Baru');
    expect($olt->fresh()->status)->toBe('inactive');
});

test('creating and updating an olt stamps who last edited it', function () {
    $creator = User::factory()->create(['roles' => ['admin']]);

    $this->actingAs($creator)
        ->post(route('network.olts.store'), [
            'code' => 'OLT-AUDIT',
            'name' => 'OLT Audit',
            'latitude' => -6.2088,
            'longitude' => 106.8456,
            'status' => 'active',
        ])
        ->assertRedirect(route('network.olts.index'));

    $olt = Olt::where('code', 'OLT-AUDIT')->firstOrFail();
    expect($olt->updated_by)->toBe($creator->id);

    $editor = User::factory()->create(['roles' => ['admin']]);

    $this->actingAs($editor)
        ->put(route('network.olts.update', $olt), [
            'code' => $olt->code,
            'name' => 'OLT Audit Updated',
            'latitude' => $olt->latitude,
            'longitude' => $olt->longitude,
            'status' => 'active',
        ])
        ->assertRedirect(route('network.olts.index'));

    expect($olt->fresh()->updated_by)->toBe($editor->id);
});

test('an olt can be deleted', function () {
    $olt = Olt::factory()->create();

    $this->actingAs(User::factory()->create())
        ->delete(route('network.olts.destroy', $olt))
        ->assertRedirect(route('network.olts.index'));

    $this->assertDatabaseMissing('olts', ['id' => $olt->id]);
});

test('an olt with odcs cannot be deleted', function () {
    $olt = Olt::factory()->hasOdcs(1)->create();

    $this->actingAs(User::factory()->create())
        ->delete(route('network.olts.destroy', $olt))
        ->assertRedirect(route('network.olts.index'));

    $this->assertDatabaseHas('olts', ['id' => $olt->id]);
});

test('an olt can be created via json for the topology test canvas', function () {
    $this->actingAs(User::factory()->create())
        ->postJson(route('network.olts.store'), [
            'code' => 'OLT-002',
            'name' => 'OLT Cabang',
            'latitude' => -8.0954,
            'longitude' => 112.1609,
            'status' => 'active',
        ])
        ->assertOk()
        ->assertJson(['success' => true]);

    $this->assertDatabaseHas('olts', ['code' => 'OLT-002']);
});

test('an olt with odcs cannot be deleted via json', function () {
    $olt = Olt::factory()->hasOdcs(1)->create();

    $this->actingAs(User::factory()->create())
        ->deleteJson(route('network.olts.destroy', $olt))
        ->assertStatus(422)
        ->assertJson(['success' => false]);

    $this->assertDatabaseHas('olts', ['id' => $olt->id]);
});

test('an olt can be created with its pon list, each pon active with power or inactive', function () {
    $this->actingAs(User::factory()->create())
        ->postJson(route('network.olts.store'), [
            'code' => 'OLT-PON',
            'name' => 'OLT Pon',
            'latitude' => -8.1,
            'longitude' => 112.1,
            'status' => 'active',
            'pon_ports' => [
                ['is_active' => true, 'output_power_dbm' => 9],
                ['is_active' => false, 'output_power_dbm' => 7],
                ['is_active' => true, 'output_power_dbm' => 8.5],
                ['is_active' => false, 'output_power_dbm' => null],
            ],
        ])
        ->assertOk();

    $ports = Olt::where('code', 'OLT-PON')->firstOrFail()->ponPorts()->orderBy('pon_number')->get();

    expect($ports->pluck('pon_number')->all())->toBe([1, 2, 3, 4])
        ->and($ports->pluck('is_active')->all())->toBe([true, false, true, false])
        ->and($ports->pluck('output_power_dbm')->all())->toBe([9.0, null, 8.5, null]);
});

test('an active pon needs an output power', function () {
    $this->actingAs(User::factory()->create())
        ->postJson(route('network.olts.store'), [
            'code' => 'OLT-PON',
            'name' => 'OLT Pon',
            'latitude' => -8.1,
            'longitude' => 112.1,
            'status' => 'active',
            'pon_ports' => [['is_active' => true, 'output_power_dbm' => null]],
        ])
        ->assertJsonValidationErrors('pon_ports.0.output_power_dbm');
});

test('updating an olt resizes its pon list and recalculates odcs on a deactivated pon', function () {
    withoutJointLosses();
    $olt = Olt::factory()->create();
    OltPonPort::factory()->for($olt)->create(['pon_number' => 1, 'output_power_dbm' => 9.0]);
    OltPonPort::factory()->for($olt)->create(['pon_number' => 2, 'output_power_dbm' => 8.0]);
    OltPonPort::factory()->for($olt)->create(['pon_number' => 3, 'output_power_dbm' => 7.0]);
    $odc = Odc::factory()->for($olt)->create(['pon_port' => 2, 'splitter_ratio' => '1:4']);
    app(PonCascadeService::class)->recalculateOdc($odc);
    expect($odc->fresh()->input_db)->toBe(8.0);

    $this->actingAs(User::factory()->create())
        ->putJson(route('network.olts.update', $olt), [
            'code' => $olt->code,
            'name' => $olt->name,
            'latitude' => -8.2,
            'longitude' => 112.2,
            'status' => 'active',
            'pon_ports' => [
                ['is_active' => true, 'output_power_dbm' => 9.5],
                ['is_active' => false],
            ],
        ])
        ->assertOk();

    expect($olt->fresh()->latitude)->toBe(-8.2)
        ->and($olt->ponPorts()->count())->toBe(2)
        ->and($olt->ponPorts()->where('pon_number', 1)->value('output_power_dbm'))->toBe(9.5)
        ->and($odc->fresh()->input_db)->toBeNull();
});

test('updating an olt without a pon list keeps its pons', function () {
    $olt = Olt::factory()->create();
    OltPonPort::factory()->for($olt)->create(['pon_number' => 1]);

    $this->actingAs(User::factory()->create())
        ->put(route('network.olts.update', $olt), [
            'code' => $olt->code,
            'name' => 'OLT Ganti Nama',
            'latitude' => $olt->latitude,
            'longitude' => $olt->longitude,
            'status' => 'active',
        ])
        ->assertRedirect(route('network.olts.index'));

    expect($olt->ponPorts()->count())->toBe(1);
});
