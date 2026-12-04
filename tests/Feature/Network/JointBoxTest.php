<?php

use App\Models\JointBox;
use App\Models\Odc;
use App\Models\Olt;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

function jointBoxPayload(Odc $odc, array $overrides = []): array
{
    return [
        'odc_id' => $odc->id,
        'code' => 'JB-001',
        'name' => 'JB Tiang Masjid',
        'core_count' => 12,
        'cable_color' => 'blue',
        'core_colors' => ['blue', 'orange'],
        'notes' => 'Sambungan putus diperbaiki.',
        ...$overrides,
    ];
}

test('a joint box can be put on the cable feeding an odc', function () {
    $odc = Odc::factory()->create();

    $this->actingAs(User::factory()->create())
        ->postJson(route('network.joint-boxes.store'), jointBoxPayload($odc))
        ->assertCreated()
        ->assertJsonPath('joint_box.core_count', 12);

    $jointBox = $odc->fresh()->jointBox;

    expect($jointBox->code)->toBe('JB-001')
        ->and($jointBox->core_colors)->toBe(['blue', 'orange'])
        ->and($jointBox->latitude)->toBeNull();
});

test('an odc can only have one joint box', function () {
    $odc = Odc::factory()->create();
    JointBox::factory()->for($odc)->create();

    $this->actingAs(User::factory()->create())
        ->postJson(route('network.joint-boxes.store'), jointBoxPayload($odc, ['code' => 'JB-002']))
        ->assertJsonValidationErrors('odc_id');
});

test('joint box core count and colors must be valid', function () {
    $odc = Odc::factory()->create();

    $this->actingAs(User::factory()->create())
        ->postJson(route('network.joint-boxes.store'), jointBoxPayload($odc, [
            'core_count' => 5,
            'cable_color' => 'pink-ish',
            'core_colors' => ['blue', 'blue', 'magenta'],
        ]))
        ->assertJsonValidationErrors(['core_count', 'cable_color', 'core_colors.1', 'core_colors.2']);
});

test('a joint box can be updated and keeps its own code', function () {
    $jointBox = JointBox::factory()->create(['code' => 'JB-009']);

    $this->actingAs(User::factory()->create())
        ->putJson(route('network.joint-boxes.update', $jointBox), jointBoxPayload($jointBox->odc, [
            'code' => 'JB-009',
            'core_count' => 24,
            'core_colors' => null,
        ]))
        ->assertOk();

    expect($jointBox->fresh()->core_count)->toBe(24)
        ->and($jointBox->fresh()->core_colors)->toBeNull();
});

test('deleting a joint box leaves the odc in place', function () {
    $jointBox = JointBox::factory()->create();

    $this->actingAs(User::factory()->create())
        ->deleteJson(route('network.joint-boxes.destroy', $jointBox))
        ->assertOk();

    expect(JointBox::count())->toBe(0)
        ->and(Odc::count())->toBe(1);
});

test('the topology page includes each odc joint box and the color options', function () {
    $olt = Olt::factory()->create();
    $odc = Odc::factory()->for($olt)->create();
    $jointBox = JointBox::factory()->for($odc)->create(['core_count' => 48]);

    $this->actingAs(User::factory()->create())
        ->get(route('network.topology'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('olts.0.odcs.0.joint_box.id', $jointBox->id)
            ->where('olts.0.odcs.0.joint_box.core_count', 48)
            ->has('jointBoxConfig.fiberColors.blue')
            ->has('jointBoxConfig.coreCounts'));
});

test('joint box diagram position can be saved and reset', function () {
    $jointBox = JointBox::factory()->create();
    $user = User::factory()->create();

    $this->actingAs($user)
        ->patchJson(route('network.topology.joint-boxes.position', $jointBox), [
            'diagram_x' => 200,
            'diagram_y' => 300,
        ])
        ->assertOk();

    expect($jointBox->fresh()->diagram_x)->toBe(200.0);

    $this->actingAs($user)->deleteJson(route('network.topology.positions.reset'))->assertOk();

    expect($jointBox->fresh()->diagram_x)->toBeNull();
});

test('users without network permission cannot manage joint boxes', function () {
    $odc = Odc::factory()->create();
    $collector = User::factory()->create(['roles' => ['collector']]);

    $this->actingAs($collector)
        ->postJson(route('network.joint-boxes.store'), jointBoxPayload($odc))
        ->assertForbidden();
});

test('one physical joint box can serve several odcs under the same code and name', function () {
    $olt = Olt::factory()->create();
    $firstOdc = Odc::factory()->for($olt)->create();
    $secondOdc = Odc::factory()->for($olt)->create();
    $user = User::factory()->create();

    $this->actingAs($user)
        ->postJson(route('network.joint-boxes.store'), jointBoxPayload($firstOdc, ['core_colors' => ['blue']]))
        ->assertCreated();

    $this->actingAs($user)
        ->postJson(route('network.joint-boxes.store'), jointBoxPayload($secondOdc, ['core_colors' => ['orange']]))
        ->assertCreated();

    expect(JointBox::where('code', 'JB-001')->where('name', 'JB Tiang Masjid')->count())->toBe(2);
});
