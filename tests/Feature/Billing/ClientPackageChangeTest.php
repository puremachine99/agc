<?php

use App\Models\Client;
use App\Models\Invoice;
use App\Models\Package;
use App\Models\Sales;
use App\Models\User;

// Both endpoints sit behind password confirmation; these tests cover the
// business rules, so the password is treated as freshly confirmed.
beforeEach(fn () => $this->withSession(['auth.password_confirmed_at' => time()]));

function createClientOnPackage(Package $package, array $overrides = []): Client
{
    $sales = Sales::factory()->create();

    return Client::create(array_merge([
        'sales_id' => $sales->id,
        'package_id' => $package->id,
        'name' => 'Client Test',
        'status' => 'active',
        'billing_due_day' => 15,
        'joined_at' => now(),
    ], $overrides));
}

test('guests cannot change a client package', function () {
    $package = Package::create(['name' => 'A', 'price' => 100000, 'is_active' => true]);
    $client = createClientOnPackage($package);
    $newPackage = Package::create(['name' => 'B', 'price' => 150000, 'is_active' => true]);

    $this->patch(route('billing.clients.package.update', $client), ['package_id' => $newPackage->id])
        ->assertRedirect(route('login'));
});

test('a non-admin cannot change a client package', function () {
    $package = Package::create(['name' => 'A', 'price' => 100000, 'is_active' => true]);
    $client = createClientOnPackage($package);
    $newPackage = Package::create(['name' => 'B', 'price' => 150000, 'is_active' => true]);

    $this->actingAs(User::factory()->create(['roles' => ['collector']]))
        ->patch(route('billing.clients.package.update', $client), ['package_id' => $newPackage->id])
        ->assertForbidden();
});

test('an admin can change a client package and it records an audit entry', function () {
    $package = Package::create(['name' => 'Paket A', 'price' => 100000, 'is_active' => true]);
    $client = createClientOnPackage($package);
    $newPackage = Package::create(['name' => 'Paket B', 'price' => 150000, 'is_active' => true]);

    $admin = User::factory()->create(['roles' => ['admin']]);

    $this->actingAs($admin)
        ->patch(route('billing.clients.package.update', $client), [
            'package_id' => $newPackage->id,
            'note' => 'Upgrade atas permintaan client',
        ])
        ->assertRedirect();

    $client->refresh();
    expect($client->package_id)->toBe($newPackage->id);

    $change = $client->packageChanges()->sole();

    expect($change->old_package_id)->toBe($package->id)
        ->and($change->old_price)->toBe(100000.0)
        ->and($change->new_package_id)->toBe($newPackage->id)
        ->and($change->new_price)->toBe(150000.0)
        ->and($change->changed_by)->toBe($admin->id)
        ->and($change->note)->toBe('Upgrade atas permintaan client');
});

test('changing package to the one already active is rejected', function () {
    $package = Package::create(['name' => 'Paket A', 'price' => 100000, 'is_active' => true]);
    $client = createClientOnPackage($package);

    $this->actingAs(User::factory()->create(['roles' => ['admin']]))
        ->patch(route('billing.clients.package.update', $client), ['package_id' => $package->id])
        ->assertSessionHasErrors('package_id');
});

test('a package change takes effect this month when this month is not billed yet', function () {
    $package = Package::create(['name' => 'Paket A', 'price' => 100000, 'is_active' => true]);
    $client = createClientOnPackage($package);
    $newPackage = Package::create(['name' => 'Paket B', 'price' => 150000, 'is_active' => true]);

    $this->actingAs(User::factory()->create(['roles' => ['admin']]))
        ->patch(route('billing.clients.package.update', $client), ['package_id' => $newPackage->id]);

    $change = $client->packageChanges()->sole();

    expect($change->effective_month)->toBe(now()->month)
        ->and($change->effective_year)->toBe(now()->year);
});

test('a package change takes effect next month when this month is already billed, and past invoices are untouched', function () {
    $package = Package::create(['name' => 'Paket A', 'price' => 100000, 'is_active' => true]);
    $client = createClientOnPackage($package);

    $januaryInvoice = Invoice::create([
        'client_id' => $client->id,
        'period_month' => now()->subMonth()->month,
        'period_year' => now()->subMonth()->year,
        'amount' => 100000,
        'status' => 'paid',
        'due_date' => now()->subMonth(),
    ]);

    $thisMonthInvoice = Invoice::create([
        'client_id' => $client->id,
        'period_month' => now()->month,
        'period_year' => now()->year,
        'amount' => 100000,
        'status' => 'unpaid',
        'due_date' => now(),
    ]);

    $newPackage = Package::create(['name' => 'Paket B', 'price' => 150000, 'is_active' => true]);

    $this->actingAs(User::factory()->create(['roles' => ['admin']]))
        ->patch(route('billing.clients.package.update', $client), ['package_id' => $newPackage->id]);

    $change = $client->packageChanges()->sole();
    $expectedNext = now()->addMonthNoOverflow();

    expect($change->effective_month)->toBe($expectedNext->month)
        ->and($change->effective_year)->toBe($expectedNext->year)
        ->and($januaryInvoice->fresh()->amount)->toBe(100000.0)
        ->and($thisMonthInvoice->fresh()->amount)->toBe(100000.0);
});

test('changing a client package requires a recently confirmed password', function () {
    $package = Package::create(['name' => 'Paket A', 'price' => 100000, 'is_active' => true]);
    $client = createClientOnPackage($package);
    $newPackage = Package::create(['name' => 'Paket B', 'price' => 150000, 'is_active' => true]);

    $this->withSession(['auth.password_confirmed_at' => null])
        ->actingAs(User::factory()->create(['roles' => ['admin']]))
        ->patch(route('billing.clients.package.update', $client), ['package_id' => $newPackage->id])
        ->assertRedirect(route('password.confirm'));

    expect($client->fresh()->package_id)->toBe($package->id);
});
