<?php

use App\Http\Controllers\Developer\ImpersonationController;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('non-admin users cannot access impersonation', function () {
    $sales = User::factory()->create(['roles' => ['sales']]);
    $target = User::factory()->create(['roles' => ['collector']]);

    $this->actingAs($sales)
        ->get(route('developer.impersonate.index'))
        ->assertForbidden();

    $this->actingAs($sales)
        ->withSession(['auth.password_confirmed_at' => time()])
        ->post(route('developer.impersonate.store', $target))
        ->assertForbidden();

    $this->assertAuthenticatedAs($sales);
});

test('admin sees the user list with impersonation eligibility', function () {
    $admin = User::factory()->create(['roles' => ['admin'], 'name' => 'A Admin']);
    User::factory()->create(['roles' => ['sales'], 'name' => 'B Sales']);

    $this->actingAs($admin)
        ->get(route('developer.impersonate.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('developer/Impersonate')
            ->has('users', 2)
            ->where('users.0.can_impersonate', false)
            ->where('users.1.can_impersonate', true)
        );
});

test('impersonation requires password confirmation', function () {
    $admin = User::factory()->create(['roles' => ['admin']]);
    $target = User::factory()->create(['roles' => ['sales']]);

    $this->actingAs($admin)
        ->post(route('developer.impersonate.store', $target))
        ->assertRedirect(route('password.confirm'));

    $this->assertAuthenticatedAs($admin);
});

test('admin can impersonate a user and switch back', function () {
    $admin = User::factory()->create(['roles' => ['admin']]);
    $target = User::factory()->create(['roles' => ['sales']]);

    $this->actingAs($admin)
        ->withSession(['auth.password_confirmed_at' => time()])
        ->post(route('developer.impersonate.store', $target))
        ->assertRedirect(route('dashboard'))
        ->assertSessionHas(ImpersonationController::SESSION_KEY, $admin->id);

    $this->assertAuthenticatedAs($target);

    $this->get(route('guide.index'))
        ->assertInertia(fn (Assert $page) => $page->where('auth.impersonating', true));

    $this->get(route('developer.impersonate.index'))->assertForbidden();

    $this->post(route('impersonate.stop'))
        ->assertRedirect(route('developer.impersonate.index'))
        ->assertSessionMissing(ImpersonationController::SESSION_KEY);

    $this->assertAuthenticatedAs($admin);
});

test('admin cannot impersonate another admin or themselves', function () {
    $admin = User::factory()->create(['roles' => ['admin']]);
    $otherAdmin = User::factory()->create(['roles' => ['admin', 'sales']]);

    foreach ([$admin, $otherAdmin] as $target) {
        $this->actingAs($admin)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->post(route('developer.impersonate.store', $target))
            ->assertRedirect(route('developer.impersonate.index'));

        $this->assertAuthenticatedAs($admin);
    }
});

test('stopping without an active impersonation does nothing', function () {
    $sales = User::factory()->create(['roles' => ['sales']]);

    $this->actingAs($sales)
        ->post(route('impersonate.stop'))
        ->assertRedirect(route('dashboard'));

    $this->assertAuthenticatedAs($sales);
});
