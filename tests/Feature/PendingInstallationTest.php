<?php

use App\Models\Client;
use App\Models\Package;
use App\Models\Sales;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\BillingService;

function createPendingInstallationClient(string $status = Client::STATUS_PENDING_INSTALLATION): Client
{
    $package = Package::create(['name' => 'Paket Uji', 'price' => 150000, 'is_active' => true]);

    return Client::create([
        'sales_id' => Sales::factory()->create()->id,
        'package_id' => $package->id,
        'name' => 'Pak Budi Uji',
        'status' => $status,
        'billing_due_day' => 15,
        'joined_at' => now()->subMonths(2),
    ]);
}

test('a client waiting for installation is not invoiced', function () {
    createPendingInstallationClient();

    $generated = app(BillingService::class)->generateMonthlyInvoices(now()->month, now()->year);

    expect($generated)->toBe(0);
});

test('completing the psb work order activates the client so it starts being billed', function () {
    $client = createPendingInstallationClient();
    $workOrder = WorkOrder::create(['client_id' => $client->id, 'type' => 'psb', 'status' => 'in_progress']);

    $this->actingAs(User::factory()->create(['roles' => ['admin']]))
        ->put(route('teknisi.work-orders.update', $workOrder), [
            'client_id' => $client->id,
            'type' => 'psb',
            'status' => 'completed',
        ])
        ->assertRedirect(route('teknisi.work-orders.index'));

    expect($client->fresh()->status)->toBe(Client::STATUS_ACTIVE);
    expect(app(BillingService::class)->generateMonthlyInvoices(now()->month, now()->year))->toBe(1);
});

test('an unfinished psb work order keeps the client waiting', function () {
    $client = createPendingInstallationClient();
    $workOrder = WorkOrder::create(['client_id' => $client->id, 'type' => 'psb', 'status' => 'pending']);

    $this->actingAs(User::factory()->create(['roles' => ['admin']]))
        ->put(route('teknisi.work-orders.update', $workOrder), [
            'client_id' => $client->id,
            'type' => 'psb',
            'status' => 'in_progress',
        ]);

    expect($client->fresh()->status)->toBe(Client::STATUS_PENDING_INSTALLATION);
});

test('completing a maintenance work order does not reactivate a suspended client', function () {
    $client = createPendingInstallationClient('suspended');
    $workOrder = WorkOrder::create(['client_id' => $client->id, 'type' => 'maintenance', 'status' => 'pending']);

    $this->actingAs(User::factory()->create(['roles' => ['admin']]))
        ->put(route('teknisi.work-orders.update', $workOrder), [
            'client_id' => $client->id,
            'type' => 'maintenance',
            'status' => 'completed',
        ]);

    expect($client->fresh()->status)->toBe('suspended');
});

test('admin can set a client to waiting for installation', function () {
    $client = createPendingInstallationClient(Client::STATUS_ACTIVE);

    $this->actingAs(User::factory()->create(['roles' => ['admin']]))
        ->put(route('clients.update', $client), [
            'sales_id' => $client->sales_id,
            'package_id' => $client->package_id,
            'name' => $client->name,
            'status' => Client::STATUS_PENDING_INSTALLATION,
            'billing_due_day' => 15,
            'joined_at' => now()->toDateString(),
        ])
        ->assertSessionHasNoErrors();

    expect($client->fresh()->status)->toBe(Client::STATUS_PENDING_INSTALLATION);
});
