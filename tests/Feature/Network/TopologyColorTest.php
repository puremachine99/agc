<?php

use App\Models\AppSetting;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

$colors = [
    'olt' => '#112233',
    'odc' => '#445566',
    'odp' => '#778899',
    'client' => '#AABBCC',
];

test('the topology page shares the default node colors', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('network.topology'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('typeColors', AppSetting::DEFAULT_TOPOLOGY_COLORS));
});

test('node colors can be changed and are shown on the topology page', function () use ($colors) {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->putJson(route('network.topology.colors.update'), $colors)
        ->assertOk()
        ->assertJsonPath('colors.client', '#aabbcc');

    $this->actingAs($user)
        ->get(route('network.topology'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('typeColors.olt', '#112233')
            ->where('typeColors.client', '#aabbcc'));
});

test('invalid node colors are rejected', function () use ($colors) {
    $this->actingAs(User::factory()->create())
        ->putJson(route('network.topology.colors.update'), [...$colors, 'odp' => 'red'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('odp');
});

test('users without network update permission cannot change node colors', function () use ($colors) {
    $this->actingAs(User::factory()->create(['roles' => ['collector']]))
        ->putJson(route('network.topology.colors.update'), $colors)
        ->assertForbidden();

    expect(AppSetting::query()->count())->toBe(0);
});
