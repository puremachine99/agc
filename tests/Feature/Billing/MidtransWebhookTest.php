<?php

use App\Models\Client;
use App\Models\Invoice;
use App\Models\Package;
use App\Models\Payment;
use App\Models\Sales;
use App\Services\PaymentGateways\MidtransGateway;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

function createInvoiceAwaitingGatewayPayment(): Invoice
{
    config(['services.midtrans.server_key' => 'test-server-key']);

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
        'status' => 'active',
        'billing_due_day' => 15,
        'joined_at' => now(),
    ]);

    return Invoice::create([
        'client_id' => $client->id,
        'period_month' => 8,
        'period_year' => 2026,
        'amount' => 100000,
        'status' => 'pending',
        'due_date' => now(),
        'gateway_order_id' => 'INV-1-1234567890',
        'gateway_token' => 'fake-token',
    ]);
}

function midtransSignature(string $orderId, string $statusCode, string $grossAmount): string
{
    return hash('sha512', $orderId.$statusCode.$grossAmount.config('services.midtrans.server_key'));
}

test('a valid settlement webhook marks the invoice paid and records a payment', function () {
    $invoice = createInvoiceAwaitingGatewayPayment();

    $payload = [
        'order_id' => $invoice->gateway_order_id,
        'status_code' => '200',
        'gross_amount' => '100000.00',
        'transaction_status' => 'settlement',
    ];
    $payload['signature_key'] = midtransSignature($payload['order_id'], $payload['status_code'], $payload['gross_amount']);

    $this->postJson(route('webhooks.midtrans'), $payload)->assertOk();

    $invoice->refresh();

    expect($invoice->status)->toBe('paid');

    $payment = $invoice->payments()->sole();

    expect($payment->method)->toBe('midtrans')
        ->and($payment->amount)->toBe(100000.0);
});

test('a webhook with an invalid signature is rejected and the invoice is left untouched', function () {
    $invoice = createInvoiceAwaitingGatewayPayment();

    $payload = [
        'order_id' => $invoice->gateway_order_id,
        'status_code' => '200',
        'gross_amount' => '100000.00',
        'transaction_status' => 'settlement',
        'signature_key' => 'not-the-right-signature',
    ];

    $this->postJson(route('webhooks.midtrans'), $payload)->assertForbidden();

    expect($invoice->fresh()->status)->toBe('pending')
        ->and(Payment::count())->toBe(0);
});

test('a pending transaction status keeps the invoice pending without creating a payment', function () {
    $invoice = createInvoiceAwaitingGatewayPayment();

    $payload = [
        'order_id' => $invoice->gateway_order_id,
        'status_code' => '201',
        'gross_amount' => '100000.00',
        'transaction_status' => 'pending',
    ];
    $payload['signature_key'] = midtransSignature($payload['order_id'], $payload['status_code'], $payload['gross_amount']);

    $this->postJson(route('webhooks.midtrans'), $payload)->assertOk();

    expect($invoice->fresh()->status)->toBe('pending')
        ->and(Payment::count())->toBe(0);
});

test('a re-sent settlement webhook does not record the payment twice', function () {
    $invoice = createInvoiceAwaitingGatewayPayment();

    $payload = [
        'order_id' => $invoice->gateway_order_id,
        'status_code' => '200',
        'gross_amount' => '100000.00',
        'transaction_status' => 'settlement',
    ];
    $payload['signature_key'] = midtransSignature($payload['order_id'], $payload['status_code'], $payload['gross_amount']);

    $this->postJson(route('webhooks.midtrans'), $payload)->assertOk();
    $this->postJson(route('webhooks.midtrans'), $payload)->assertOk();

    expect($invoice->payments()->count())->toBe(1);
});

test('paying an older payment link still settles the invoice', function () {
    $invoice = createInvoiceAwaitingGatewayPayment();
    $olderOrderId = "INV-{$invoice->id}-1000000000";
    $invoice->update(['gateway_order_id' => "INV-{$invoice->id}-2000000000"]);

    $payload = [
        'order_id' => $olderOrderId,
        'status_code' => '200',
        'gross_amount' => '100000.00',
        'transaction_status' => 'settlement',
    ];
    $payload['signature_key'] = midtransSignature($payload['order_id'], $payload['status_code'], $payload['gross_amount']);

    $this->postJson(route('webhooks.midtrans'), $payload)->assertOk();

    expect($invoice->fresh()->status)->toBe('paid')
        ->and($invoice->payments()->count())->toBe(1);
});

test('an older payment link expiring does not touch the current one', function () {
    $invoice = createInvoiceAwaitingGatewayPayment();
    $invoice->update(['gateway_order_id' => "INV-{$invoice->id}-2000000000"]);

    $payload = [
        'order_id' => "INV-{$invoice->id}-1000000000",
        'status_code' => '407',
        'gross_amount' => '100000.00',
        'transaction_status' => 'expire',
    ];
    $payload['signature_key'] = midtransSignature($payload['order_id'], $payload['status_code'], $payload['gross_amount']);

    $this->postJson(route('webhooks.midtrans'), $payload)->assertOk();

    expect($invoice->fresh()->status)->toBe('pending');
});

test('snap payments are limited to QRIS and virtual accounts with an expiry', function () {
    $invoice = createInvoiceAwaitingGatewayPayment();
    config([
        'services.midtrans.enabled_payments' => ['other_qris', 'bca_va', 'bri_va'],
        'services.midtrans.expiry_hours' => 24,
    ]);

    Http::fake([
        '*/snap/v1/transactions' => Http::response([
            'token' => 'snap-token',
            'redirect_url' => 'https://app.sandbox.midtrans.com/snap/v4/redirection/snap-token',
        ]),
    ]);

    app(MidtransGateway::class)->charge($invoice);

    Http::assertSent(fn (Request $request) => $request['enabled_payments'] === ['other_qris', 'bca_va', 'bri_va']
        && $request['expiry']['unit'] === 'hours'
        && $request['expiry']['duration'] === 24
        && str_starts_with($request['transaction_details']['order_id'], "INV-{$invoice->id}-"));

    expect($invoice->fresh()->gateway_token)->toBe('snap-token');
});

test('the default payment methods are QRIS plus bank virtual accounts', function () {
    expect(config('services.midtrans.enabled_payments'))
        ->toContain('other_qris', 'bca_va', 'bni_va', 'bri_va', 'permata_va', 'echannel')
        ->not->toContain('credit_card', 'indomaret', 'alfamart');
});
