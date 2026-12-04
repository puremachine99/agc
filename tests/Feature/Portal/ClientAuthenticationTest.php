<?php

use App\Models\Client;
use App\Models\Package;
use App\Models\Sales;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

function createPortalClient(array $overrides = []): Client
{
    $package = Package::create([
        'name' => 'Paket Test',
        'price' => 100000,
        'is_active' => true,
    ]);

    $sales = Sales::factory()->create();

    return Client::create(array_merge([
        'sales_id' => $sales->id,
        'package_id' => $package->id,
        'name' => 'Client Test',
        'phone' => '081200000000',
        'password' => Hash::make('rahasia123'),
        'status' => 'active',
        'billing_due_day' => 15,
        'joined_at' => now(),
    ], $overrides));
}

test('a client can log in with the correct phone number and password', function () {
    $client = createPortalClient();

    $this->post(route('portal.login.store'), [
        'phone' => '081200000000',
        'password' => 'rahasia123',
    ])->assertRedirect(route('portal.dashboard'));

    $this->assertAuthenticatedAs($client, 'client');
});

test('a client cannot log in with the wrong password', function () {
    createPortalClient();

    $this->post(route('portal.login.store'), [
        'phone' => '081200000000',
        'password' => 'wrong-password',
    ])->assertSessionHasErrors('phone');

    $this->assertGuest('client');
});

test('a guest hitting the client dashboard is redirected to the portal login, not the admin login', function () {
    $this->get(route('portal.dashboard'))
        ->assertRedirect(route('portal.login'));
});

test('an already logged in admin hitting the client dashboard is still redirected to the portal login', function () {
    $admin = User::factory()->create(['roles' => ['admin']]);

    $this->actingAs($admin)
        ->get(route('portal.dashboard'))
        ->assertRedirect(route('portal.login'));
});

test('logging out clears only the client guard, leaving an admin session untouched', function () {
    $client = createPortalClient();
    $admin = User::factory()->create(['roles' => ['admin']]);

    // Log into both guards without using actingAs() twice, which would
    // also flip the *default* guard to whichever call came last.
    Auth::guard('web')->login($admin);
    Auth::guard('client')->login($client);

    $this->post(route('portal.logout'))->assertRedirect(route('landing'));

    $this->assertGuest('client');
    $this->assertAuthenticatedAs($admin);
});
