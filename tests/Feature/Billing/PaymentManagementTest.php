<?php

use App\Models\Client;
use App\Models\CollectorList;
use App\Models\Commission;
use App\Models\Invoice;
use App\Models\Package;
use App\Models\Payment;
use App\Models\Sales;
use App\Models\User;

function managedClient(?int $collectorId = null): Client
{
    $package = Package::create(['name' => 'Paket Kelola', 'price' => 100000, 'is_active' => true]);
    $list = $collectorId ? CollectorList::create(['name' => 'List A', 'collector_id' => $collectorId]) : null;

    return Client::create([
        'sales_id' => Sales::factory()->create()->id,
        'package_id' => $package->id,
        'collector_list_id' => $list?->id,
        'name' => 'Client Kelola',
        'status' => 'active',
        'billing_due_day' => 10,
        'joined_at' => now(),
    ]);
}

function confirmedAdmin(): User
{
    test()->actingAs($admin = User::factory()->create())
        ->withSession(['auth.password_confirmed_at' => time()]);

    return $admin;
}

test('history entry records the chosen collector without landing in undeposited cash', function () {
    $collector = User::factory()->create();
    $client = managedClient($collector->id);
    confirmedAdmin();

    $this->post(route('billing.clients.payment-history.store', $client), [
        'rows' => [['paid_at' => '2025-03-05']],
        'method' => 'cash',
        'collector_id' => $collector->id,
    ])->assertSessionHasNoErrors();

    $payment = Payment::firstOrFail();
    expect($payment->collector_id)->toBe($collector->id)
        ->and($payment->is_history)->toBeTrue()
        ->and(Payment::undepositedCash()->count())->toBe(0);

    $this->get(route('billing.payments'))->assertInertia(fn ($page) => $page
        ->where('clients.0.collector_id', $collector->id)
        ->where('clients.0.history_since', 202503));
});

test('payment can be edited after password confirmation', function () {
    $client = managedClient();
    $collector = User::factory()->create();
    confirmedAdmin();
    $this->post(route('billing.clients.payment-history.store', $client), [
        'rows' => [['paid_at' => '2025-03-05']], 'method' => 'cash',
    ]);
    $payment = Payment::firstOrFail();

    $this->put(route('billing.payments.update', $payment), [
        'method' => 'transfer',
        'collector_id' => $collector->id,
        'reference' => 'koreksi',
        'paid_at' => '2025-03-08',
    ])->assertSessionHasNoErrors();

    $payment->refresh();
    expect($payment->method)->toBe('transfer')
        ->and($payment->collector_id)->toBe($collector->id)
        ->and($payment->paid_at->toDateString())->toBe('2025-03-08')
        ->and($payment->invoice->paid_at->toDateString())->toBe('2025-03-08');
});

test('editing or deleting asks for the password first', function () {
    $client = managedClient();
    $this->actingAs(User::factory()->create())
        ->withSession(['auth.password_confirmed_at' => time()])
        ->post(route('billing.clients.payment-history.store', $client), [
            'rows' => [['paid_at' => '2025-03-05']], 'method' => 'cash',
        ]);
    $payment = Payment::firstOrFail();

    $this->flushSession();
    $this->actingAs(User::factory()->create())
        ->delete(route('billing.payments.destroy', $payment))
        ->assertRedirect(route('password.confirm'));

    expect(Payment::count())->toBe(1);
});

test('deleting a payment reopens its invoice', function () {
    $client = managedClient();
    confirmedAdmin();
    $this->post(route('billing.clients.payment-history.store', $client), [
        'rows' => [['paid_at' => '2025-03-05']], 'method' => 'cash',
    ]);
    $payment = Payment::firstOrFail();

    $this->delete(route('billing.payments.destroy', $payment))->assertSessionHasNoErrors();

    $invoice = Invoice::firstOrFail();
    expect(Payment::count())->toBe(0)
        ->and($invoice->status)->toBe('unpaid')
        ->and($invoice->paid_at)->toBeNull();
});

test('online and commissioned history payments cannot be removed', function (string $case) {
    $client = managedClient();
    confirmedAdmin();
    $this->post(route('billing.clients.payment-history.store', $client), [
        'rows' => [['paid_at' => '2025-03-05']], 'method' => 'cash',
    ]);
    $payment = Payment::firstOrFail();

    match ($case) {
        'online' => $payment->update(['method' => 'midtrans']),
        'commission' => Commission::create([
            'sales_id' => $client->sales_id, 'client_id' => $client->id,
            'invoice_id' => $payment->invoice_id, 'type' => 'monthly', 'amount' => 5000,
        ]),
    };

    $this->delete(route('billing.payments.destroy', $payment))->assertSessionHasErrors('payment');
    expect(Payment::count())->toBe(1);
})->with(['online', 'commission']);

function unpaidInvoiceFor(Client $client, string $status = 'unpaid'): Invoice
{
    return Invoice::create([
        'client_id' => $client->id,
        'period_month' => 3,
        'period_year' => 2026,
        'amount' => 100000,
        'status' => $status,
        'due_date' => '2026-03-10',
    ]);
}

test('an admin can delete an unpaid invoice', function () {
    $invoice = unpaidInvoiceFor(managedClient());
    confirmedAdmin();

    $this->delete(route('billing.invoices.destroy', $invoice))->assertSessionHasNoErrors();

    expect(Invoice::count())->toBe(0);
});

test('invoices awaiting online payment, or whose commission was already paid out, cannot be deleted', function (string $case) {
    $client = managedClient();
    $invoice = unpaidInvoiceFor($client, $case === 'online' ? 'pending' : 'unpaid');
    confirmedAdmin();

    if ($case === 'commission_paid_out') {
        Commission::create([
            'sales_id' => $client->sales_id, 'client_id' => $client->id,
            'invoice_id' => $invoice->id, 'type' => 'monthly', 'amount' => 5000, 'status' => 'paid',
        ]);
    }

    $this->delete(route('billing.invoices.destroy', $invoice))->assertSessionHasErrors('invoice');

    expect(Invoice::count())->toBe(1);
})->with(['online', 'commission_paid_out']);

test('an invoice with a cash payment and an unpaid commission is deleted along with them', function () {
    $client = managedClient();
    $invoice = unpaidInvoiceFor($client);
    confirmedAdmin();

    Payment::create(['invoice_id' => $invoice->id, 'method' => 'cash', 'amount' => 100000, 'paid_at' => now()]);
    Commission::create([
        'sales_id' => $client->sales_id, 'client_id' => $client->id,
        'invoice_id' => $invoice->id, 'type' => 'monthly', 'amount' => 5000,
    ]);

    $this->delete(route('billing.invoices.destroy', $invoice))->assertSessionHasNoErrors();

    expect(Invoice::count())->toBe(0)
        ->and(Payment::count())->toBe(0)
        ->and(Commission::count())->toBe(0);
});

test('only roles granted invoices.delete can delete an invoice, and it asks for the password', function () {
    $invoice = unpaidInvoiceFor(managedClient());

    $this->actingAs(User::factory()->create(['roles' => ['collector']]))
        ->delete(route('billing.invoices.destroy', $invoice))
        ->assertForbidden();

    $this->withSession(['auth.password_confirmed_at' => null])
        ->actingAs(User::factory()->create(['roles' => ['admin']]))
        ->delete(route('billing.invoices.destroy', $invoice))
        ->assertRedirect(route('password.confirm'));

    expect(Invoice::count())->toBe(1);
});

test('a mistaken cash payment is deleted together with its still-unpaid commissions', function () {
    $client = managedClient();
    $invoice = unpaidInvoiceFor($client, 'paid');
    confirmedAdmin();

    $payment = Payment::create(['invoice_id' => $invoice->id, 'method' => 'cash', 'amount' => 100000, 'paid_at' => now()]);
    Commission::create([
        'sales_id' => $client->sales_id, 'client_id' => $client->id,
        'invoice_id' => $invoice->id, 'type' => 'monthly', 'amount' => 5000,
    ]);
    Commission::create([
        'sales_id' => $client->sales_id, 'client_id' => $client->id,
        'invoice_id' => null, 'type' => 'first_join', 'amount' => 50000,
    ]);

    $this->delete(route('billing.payments.destroy', $payment))->assertSessionHasNoErrors();

    expect(Payment::count())->toBe(0)
        ->and($invoice->fresh()->status)->toBe('unpaid')
        ->and(Commission::count())->toBe(0);
});

test('deleting a later payment keeps the first-join commission earned by an earlier paid invoice', function () {
    $client = managedClient();
    unpaidInvoiceFor($client, 'paid');
    $invoice = Invoice::create([
        'client_id' => $client->id, 'period_month' => 4, 'period_year' => 2026,
        'amount' => 100000, 'status' => 'paid', 'due_date' => '2026-04-10',
    ]);
    confirmedAdmin();

    $payment = Payment::create(['invoice_id' => $invoice->id, 'method' => 'cash', 'amount' => 100000, 'paid_at' => now()]);
    Commission::create([
        'sales_id' => $client->sales_id, 'client_id' => $client->id,
        'invoice_id' => $invoice->id, 'type' => 'monthly', 'amount' => 5000,
    ]);
    $firstJoin = Commission::create([
        'sales_id' => $client->sales_id, 'client_id' => $client->id,
        'invoice_id' => null, 'type' => 'first_join', 'amount' => 50000,
    ]);

    $this->delete(route('billing.payments.destroy', $payment))->assertSessionHasNoErrors();

    expect(Commission::pluck('id')->all())->toBe([$firstJoin->id]);
});

test('a payment whose commission was already paid out cannot be deleted', function () {
    $client = managedClient();
    $invoice = unpaidInvoiceFor($client, 'paid');
    confirmedAdmin();

    $payment = Payment::create(['invoice_id' => $invoice->id, 'method' => 'cash', 'amount' => 100000, 'paid_at' => now()]);
    Commission::create([
        'sales_id' => $client->sales_id, 'client_id' => $client->id,
        'invoice_id' => $invoice->id, 'type' => 'monthly', 'amount' => 5000, 'status' => 'paid',
    ]);

    $this->delete(route('billing.payments.destroy', $payment))->assertSessionHasErrors('payment');

    expect(Payment::count())->toBe(1)
        ->and($invoice->fresh()->status)->toBe('paid')
        ->and(Commission::count())->toBe(1);
});

test('an admin raising a partial payment to the full amount settles the invoice', function () {
    $client = managedClient();
    $invoice = unpaidInvoiceFor($client);
    confirmedAdmin();
    $payment = Payment::create(['invoice_id' => $invoice->id, 'method' => 'cash', 'amount' => 40000, 'paid_at' => now()]);

    $this->put(route('billing.payments.update', $payment), [
        'method' => 'cash', 'collector_id' => null, 'reference' => null,
        'paid_at' => now()->toDateString(), 'amount' => 100000,
    ])->assertSessionHasNoErrors();

    expect($payment->fresh()->amount)->toBe(100000.0)
        ->and($invoice->fresh()->status)->toBe('paid');
});

test('a payment amount cannot exceed what is left on the invoice', function () {
    $client = managedClient();
    $invoice = unpaidInvoiceFor($client, 'paid');
    confirmedAdmin();
    $payment = Payment::create(['invoice_id' => $invoice->id, 'method' => 'cash', 'amount' => 100000, 'paid_at' => now()]);

    $this->put(route('billing.payments.update', $payment), [
        'method' => 'cash', 'collector_id' => null, 'reference' => null,
        'paid_at' => now()->toDateString(), 'amount' => 150000,
    ])->assertSessionHasErrors('amount');

    expect($payment->fresh()->amount)->toBe(100000.0);
});

test('an admin can move a transfer to the admin account, but not once it is deposited, and cash always stays with the collector', function () {
    $client = managedClient();
    $collector = User::factory()->create();
    confirmedAdmin();
    $this->post(route('billing.clients.payment-history.store', $client), [
        'rows' => [['paid_at' => '2025-03-05']], 'method' => 'cash',
    ]);
    $payment = Payment::firstOrFail();
    $payment->update(['collector_id' => $collector->id]);

    $edit = fn (array $data) => $this->put(route('billing.payments.update', $payment), [
        'collector_id' => $collector->id,
        'reference' => null,
        'paid_at' => '2025-03-05',
        ...$data,
    ]);

    $edit(['method' => 'transfer', 'held_by' => 'admin'])->assertSessionHasNoErrors();
    expect($payment->fresh()->held_by)->toBe('admin');

    $edit(['method' => 'cash'])->assertSessionHasNoErrors();
    expect($payment->fresh()->held_by)->toBe('collector');

    $payment->update(['deposited_at' => now()]);
    $edit(['method' => 'transfer', 'held_by' => 'admin'])->assertSessionHasErrors('held_by');
    expect($payment->fresh()->held_by)->toBe('collector');
});
