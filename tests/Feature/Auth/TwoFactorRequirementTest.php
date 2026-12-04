<?php

use App\Models\User;

test('2fa is not enforced while no roles are configured', function () {
    config(['auth.require_two_factor_roles' => []]);

    $this->actingAs(User::factory()->create(['roles' => ['admin']]))
        ->get(route('dashboard'))
        ->assertOk();
});

test('a user in a required role without 2fa is sent to the security settings', function () {
    config(['auth.require_two_factor_roles' => ['admin', 'collector']]);

    $this->actingAs(User::factory()->create(['roles' => ['collector']]))
        ->get(route('dashboard'))
        ->assertRedirect(route('security.edit'));
});

test('a user in a required role with 2fa enabled can use the admin panel', function () {
    config(['auth.require_two_factor_roles' => ['admin']]);

    $this->actingAs(User::factory()->withTwoFactor()->create(['roles' => ['admin']]))
        ->get(route('dashboard'))
        ->assertOk();
});

test('roles outside the required list are not forced to enable 2fa', function () {
    config(['auth.require_two_factor_roles' => ['admin', 'collector']]);

    $this->actingAs(User::factory()->create(['roles' => ['sales']]))
        ->get(route('dashboard'))
        ->assertOk();
});

test('the security settings page itself stays reachable without 2fa', function () {
    config(['auth.require_two_factor_roles' => ['admin']]);

    $this->withSession(['auth.password_confirmed_at' => time()])
        ->actingAs(User::factory()->create(['roles' => ['admin']]))
        ->get(route('security.edit'))
        ->assertOk();
});
