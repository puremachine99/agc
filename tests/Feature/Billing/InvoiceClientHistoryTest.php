<?php

use App\Models\Client;
use App\Models\CollectorList;
use App\Models\Invoice;
use App\Models\Package;
use App\Models\Payment;
use App\Models\Sales;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();
});

/**
 * A client with two invoices, the older one paid in cash, assigned to the
 * given collector's route.
 *
 * @return array{0: Invoice, 1: Invoice}
 */
function clientWithHistory(?User $collector = null): array
{
    $package = Package::create(['name' => 'Paket Riwayat', 'price' => 100000, 'is_active' => true]);
    $list = $collector ? CollectorList::create(['name' => 'Rute Riwayat', 'collector_id' => $collector->id]) : null;
    $client = Client::create([
        'sales_id' => Sales::factory()->create()->id,
        'package_id' => $package->id,
        'collector_list_id' => $list?->id,
        'name' => 'Client Riwayat',
        'status' => 'active',
        'billing_due_day' => 10,
        'joined_at' => '2026-01-01',
    ]);
    $paid = Invoice::create([
        'client_id' => $client->id, 'period_month' => 10, 'period_year' => 2026,
        'amount' => 100000, 'status' => 'paid', 'due_date' => '2026-10-10', 'paid_at' => '2026-10-05',
    ]);
    Payment::create([
        'invoice_id' => $paid->id, 'collector_id' => $collector?->id, 'method' => 'cash',
        'amount' => 100000, 'paid_at' => '2026-10-05',
    ]);
    $open = Invoice::create([
        'client_id' => $client->id, 'period_month' => 11, 'period_year' => 2026,
        'amount' => 100000, 'status' => 'unpaid', 'due_date' => '2026-11-10',
    ]);

    return [$paid, $open];
}

test('invoice table rows no longer carry the client\'s whole history', function () {
    clientWithHistory();

    $this->actingAs(User::factory()->create())
        ->get(route('billing.invoices'))
        ->assertInertia(fn (Assert $page) => $page
            ->has('invoices.data.0.client.package')
            ->missing('invoices.data.0.client.invoices')
            ->missing('invoices.data.0.client.package_changes'));
});

test('the client history comes newest first with its payments', function () {
    [, $open] = clientWithHistory();

    $this->actingAs(User::factory()->create())
        ->getJson(route('billing.invoices.client-history', $open))
        ->assertOk()
        ->assertJsonCount(2, 'invoices')
        ->assertJsonPath('invoices.0.period_month', 11)
        ->assertJsonPath('invoices.1.payments.0.method', 'cash')
        ->assertJsonPath('package_changes', [])
        ->assertJsonMissingPath('invoices.0.gateway_token');
});

test('a collector sees the history of their own route only', function () {
    $collector = User::factory()->create(['roles' => ['collector']]);
    [, $open] = clientWithHistory($collector);

    $this->actingAs($collector)
        ->getJson(route('billing.invoices.client-history', $open))
        ->assertOk();

    $this->actingAs(User::factory()->create(['roles' => ['collector']]))
        ->getJson(route('billing.invoices.client-history', $open))
        ->assertForbidden();
});
