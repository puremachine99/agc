<?php

use App\Models\Client;
use App\Models\Invoice;
use App\Models\Package;
use App\Models\Sales;
use App\Services\PaymentGateways\PaymentChargeResult;
use App\Services\PaymentGateways\PaymentGateway;
use Illuminate\Support\Facades\Hash;

function createPortalClientWithInvoice(array $invoiceOverrides = []): array
{
    $package = Package::create([
        'name' => 'Paket Test',
        'price' => 100000,
        'is_active' => true,
    ]);

    $sales = Sales::factory()->create();

    $client = Client::create([
        'sales_id' => $sales->id,
        'package_id' => $package->id,
        'name' => 'Client Test',
        'phone' => '081200000000',
        'password' => Hash::make('rahasia123'),
        'status' => 'active',
        'billing_due_day' => 15,
        'joined_at' => now(),
    ]);

    $invoice = Invoice::create(array_merge([
        'client_id' => $client->id,
        'period_month' => 8,
        'period_year' => 2026,
        'amount' => 100000,
        'status' => 'unpaid',
        'due_date' => now(),
    ], $invoiceOverrides));

    return [$client, $invoice];
}

test('a client only sees their own invoices on the dashboard', function () {
    [$client, $invoice] = createPortalClientWithInvoice();
    [, $otherInvoice] = createPortalClientWithInvoice(['period_month' => 9]);

    $response = $this->actingAs($client, 'client')->get(route('portal.dashboard'));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->component('portal/Dashboard')
        ->has('invoices', 1)
        ->where('invoices.0.id', $invoice->id)
    );

    expect($otherInvoice->id)->not->toBe($invoice->id);
});

test('a client can start a gateway payment for their own invoice', function () {
    [$client, $invoice] = createPortalClientWithInvoice();

    $this->mock(PaymentGateway::class, function ($mock) use ($invoice) {
        $mock->shouldReceive('charge')
            ->once()
            ->with(\Mockery::on(fn (Invoice $arg) => $arg->id === $invoice->id))
            ->andReturn(new PaymentChargeResult('INV-1-123', 'fake-token', 'https://example.test/pay'));
    });

    $this->actingAs($client, 'client')
        ->postJson(route('portal.invoices.pay', $invoice))
        ->assertOk()
        ->assertJson([
            'order_id' => 'INV-1-123',
            'token' => 'fake-token',
            'redirect_url' => 'https://example.test/pay',
        ]);
});

test('a client cannot pay another client\'s invoice', function () {
    [$client] = createPortalClientWithInvoice();
    [, $otherInvoice] = createPortalClientWithInvoice(['period_month' => 9]);

    $this->actingAs($client, 'client')
        ->postJson(route('portal.invoices.pay', $otherInvoice))
        ->assertForbidden();
});

test('a guest cannot reach the client dashboard or pay an invoice', function () {
    [, $invoice] = createPortalClientWithInvoice();

    $this->get(route('portal.dashboard'))->assertRedirect(route('portal.login'));
    $this->postJson(route('portal.invoices.pay', $invoice))->assertUnauthorized();
});

test('the client dashboard exposes the router ip for the wifi settings button', function () {
    [$client] = createPortalClientWithInvoice();
    $client->update(['router_ip' => '192.168.1.1']);

    $this->actingAs($client, 'client')
        ->get(route('portal.dashboard'))
        ->assertInertia(fn ($page) => $page->where('client.router_ip', '192.168.1.1'));
});
