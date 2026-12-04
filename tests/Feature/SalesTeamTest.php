<?php

use App\Models\Sales;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('guests cannot access the sales team page', function () {
    $this->get(route('sales.team.index'))->assertRedirect(route('login'));
});

test('a kepala sees their own referrals on the team page', function () {
    $kepalaUser = User::factory()->create(['roles' => ['sales']]);
    $kepala = Sales::factory()->create(['user_id' => $kepalaUser->id]);
    Sales::factory()->referralOf($kepala)->create();
    Sales::factory()->create();

    $this->actingAs($kepalaUser)
        ->get(route('sales.team.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('sales/Team')
            ->where('isKepala', true)
            ->has('team', 1),
        );
});

test('a referral (non-kepala) sees an empty team and isKepala false', function () {
    $kepala = Sales::factory()->create();
    $referralUser = User::factory()->create(['roles' => ['sales']]);
    Sales::factory()->referralOf($kepala)->create(['user_id' => $referralUser->id]);

    $this->actingAs($referralUser)
        ->get(route('sales.team.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('sales/Team')
            ->where('isKepala', false)
            ->has('team', 0),
        );
});

test('a kepala can add a new referral, creating both the user and sales records', function () {
    $kepalaUser = User::factory()->create(['roles' => ['sales']]);
    $kepala = Sales::factory()->create(['user_id' => $kepalaUser->id]);

    $this->actingAs($kepalaUser)
        ->post(route('sales.team.store'), [
            'name' => 'Anak Buah Baru',
            'email' => 'anakbuah@example.com',
            'phone' => '08123456789',
            'password' => 'password123',
        ])
        ->assertRedirect(route('sales.team.index'));

    $user = User::query()->where('email', 'anakbuah@example.com')->sole();

    // A member under a kepala gets the referral role, with its own access.
    expect($user->roles)->toBe(['sales_referral'])
        ->and($user->isSalesPerson())->toBeTrue();

    $sales = $user->sales;

    expect($sales)->not->toBeNull()
        ->and($sales->parent_sales_id)->toBe($kepala->id)
        ->and($sales->status)->toBe('active');
});

test('a referral (non-kepala) cannot add their own subordinate', function () {
    $kepala = Sales::factory()->create();
    $referralUser = User::factory()->create(['roles' => ['sales']]);
    Sales::factory()->referralOf($kepala)->create(['user_id' => $referralUser->id]);

    $this->actingAs($referralUser)
        ->post(route('sales.team.store'), [
            'name' => 'Anak Buah Baru',
            'email' => 'anakbuah2@example.com',
            'password' => 'password123',
        ])
        ->assertForbidden();

    $this->assertDatabaseMissing('users', ['email' => 'anakbuah2@example.com']);
});

test('adding a referral requires a unique email', function () {
    $kepalaUser = User::factory()->create(['roles' => ['sales']]);
    Sales::factory()->create(['user_id' => $kepalaUser->id]);
    $existing = User::factory()->create();

    $this->actingAs($kepalaUser)
        ->post(route('sales.team.store'), [
            'name' => 'Anak Buah Baru',
            'email' => $existing->email,
            'password' => 'password123',
        ])
        ->assertSessionHasErrors('email');
});
