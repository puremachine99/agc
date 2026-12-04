<?php

use App\Models\Client;
use App\Models\Package;
use App\Models\Sales;
use Illuminate\Support\Facades\Hash;

function createPortalClientForPasswordTest(array $overrides = []): Client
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
        'password' => Hash::make('rahasia-lama'),
        'status' => 'active',
        'billing_due_day' => 15,
        'joined_at' => now(),
    ], $overrides));
}

test('a client can update their own password with the correct current password', function () {
    $client = createPortalClientForPasswordTest();

    $this->actingAs($client, 'client')
        ->put(route('portal.profile.password.update'), [
            'current_password' => 'rahasia-lama',
            'password' => 'rahasia-baru-123',
            'password_confirmation' => 'rahasia-baru-123',
        ])
        ->assertRedirect();

    expect(Hash::check('rahasia-baru-123', $client->fresh()->password))->toBeTrue();
});

test('a client cannot update their password with the wrong current password', function () {
    $client = createPortalClientForPasswordTest();

    $this->actingAs($client, 'client')
        ->put(route('portal.profile.password.update'), [
            'current_password' => 'password-salah',
            'password' => 'rahasia-baru-123',
            'password_confirmation' => 'rahasia-baru-123',
        ])
        ->assertSessionHasErrors('current_password');

    expect(Hash::check('rahasia-lama', $client->fresh()->password))->toBeTrue();
});

test('a guest cannot reach the client profile or password update endpoints', function () {
    $this->get(route('portal.profile.edit'))->assertRedirect(route('portal.login'));

    $this->put(route('portal.profile.password.update'), [
        'current_password' => 'x',
        'password' => 'rahasia-baru-123',
        'password_confirmation' => 'rahasia-baru-123',
    ])->assertRedirect(route('portal.login'));
});
