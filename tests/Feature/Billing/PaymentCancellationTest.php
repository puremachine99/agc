<?php

use App\Models\CashDeposit;
use App\Models\Client;
use App\Models\Commission;
use App\Models\Invoice;
use App\Models\Package;
use App\Models\Payment;
use App\Models\PaymentCancellationRequest;
use App\Models\Sales;
use App\Models\User;
use App\Notifications\PaymentCancellationRequested;
use App\Notifications\PaymentCancellationReviewed;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();
});

/**
 * A paid invoice settled by one cash payment the collector recorded, with
 * the monthly commission it earned still unpaid.
 */
function cancellablePayment(User $collector): Payment
{
    $package = Package::create(['name' => 'Paket Batal', 'price' => 100000, 'is_active' => true]);
    $client = Client::create([
        'sales_id' => Sales::factory()->create()->id,
        'package_id' => $package->id,
        'name' => 'Client Batal',
        'status' => 'active',
        'billing_due_day' => 10,
        'joined_at' => now(),
    ]);
    $invoice = Invoice::create([
        'client_id' => $client->id,
        'period_month' => 9,
        'period_year' => 2026,
        'amount' => 100000,
        'status' => 'paid',
        'due_date' => '2026-09-10',
        'paid_at' => now(),
    ]);
    Commission::create([
        'sales_id' => $client->sales_id, 'client_id' => $client->id,
        'invoice_id' => $invoice->id, 'type' => 'monthly', 'amount' => 10000,
    ]);

    return Payment::create([
        'invoice_id' => $invoice->id,
        'collector_id' => $collector->id,
        'method' => 'cash',
        'amount' => 100000,
        'paid_at' => now(),
    ]);
}

/** The factory's default user holds the admin role. */
function cancellationAdmin(): User
{
    return User::factory()->create();
}

test('a collector asks to cancel their own payment and admins are notified', function () {
    Notification::fake();
    $collector = User::factory()->create(['roles' => ['collector']]);
    $admin = cancellationAdmin();
    $payment = cancellablePayment($collector);

    $this->actingAs($collector)
        ->post(route('billing.payments.cancellation-requests.store', $payment), ['reason' => 'Salah pilih bulan, harusnya November'])
        ->assertSessionHasNoErrors();

    $request = PaymentCancellationRequest::sole();
    expect($request->status)->toBe(PaymentCancellationRequest::PENDING)
        ->and($request->snapshot['client'])->toBe('Client Batal')
        ->and($request->snapshot['amount'])->toEqual(100000)
        ->and(Payment::count())->toBe(1);

    Notification::assertSentTo($admin, PaymentCancellationRequested::class);
});

test('a collector cannot ask to cancel someone else\'s payment, nor ask twice', function () {
    $collector = User::factory()->create(['roles' => ['collector']]);
    $payment = cancellablePayment($collector);

    $this->actingAs(User::factory()->create(['roles' => ['collector']]))
        ->post(route('billing.payments.cancellation-requests.store', $payment), ['reason' => 'Bukan punya saya'])
        ->assertSessionHasErrors('reason');

    $this->actingAs($collector)->post(route('billing.payments.cancellation-requests.store', $payment), ['reason' => 'Salah input bulan']);
    $this->actingAs($collector)
        ->post(route('billing.payments.cancellation-requests.store', $payment), ['reason' => 'Salah input bulan lagi'])
        ->assertSessionHasErrors('reason');

    expect(PaymentCancellationRequest::count())->toBe(1);
});

test('a collector cannot carry out a cancellation', function () {
    $collector = User::factory()->create(['roles' => ['collector']]);
    $request = PaymentCancellationRequest::factory()->create([
        'payment_id' => cancellablePayment($collector)->id,
        'requested_by' => $collector->id,
    ]);

    $this->actingAs($collector)
        ->withSession(['auth.password_confirmed_at' => time()])
        ->patch(route('billing.payment-cancellations.approve', $request))
        ->assertForbidden();

    expect(Payment::count())->toBe(1);
});

test('approving deletes the handed-in payment, reopens the invoice, revokes its commission and re-totals the setoran', function () {
    Notification::fake();
    $collector = User::factory()->create(['roles' => ['collector']]);
    $payment = cancellablePayment($collector);
    $keep = Payment::create([
        'invoice_id' => Invoice::create([
            'client_id' => $payment->invoice->client_id, 'period_month' => 11, 'period_year' => 2026,
            'amount' => 100000, 'status' => 'paid', 'due_date' => '2026-11-10', 'paid_at' => now(),
        ])->id,
        'collector_id' => $collector->id, 'method' => 'cash', 'amount' => 100000, 'paid_at' => now(),
    ]);
    $deposit = CashDeposit::factory()->approved()->create(['collector_id' => $collector->id, 'amount' => 200000, 'payments_count' => 2]);
    Payment::whereKey([$payment->id, $keep->id])->update(['cash_deposit_id' => $deposit->id, 'deposited_at' => now()]);
    $request = PaymentCancellationRequest::factory()->create(['payment_id' => $payment->id, 'requested_by' => $collector->id]);

    $this->actingAs(cancellationAdmin())
        ->withSession(['auth.password_confirmed_at' => time()])
        ->patch(route('billing.payment-cancellations.approve', $request))
        ->assertSessionHasNoErrors();

    expect(Payment::find($payment->id))->toBeNull()
        ->and($payment->invoice->fresh()->status)->toBe('unpaid')
        ->and(Commission::where('invoice_id', $payment->invoice_id)->count())->toBe(0)
        ->and($deposit->fresh())->amount->toBe(100000.0)->payments_count->toBe(1)
        ->and($request->fresh()->status)->toBe(PaymentCancellationRequest::APPROVED)
        ->and($request->fresh()->payment_id)->toBeNull();

    Notification::assertSentTo($collector, PaymentCancellationReviewed::class);
});

test('approving needs the password confirmed', function () {
    $collector = User::factory()->create(['roles' => ['collector']]);
    $request = PaymentCancellationRequest::factory()->create([
        'payment_id' => cancellablePayment($collector)->id,
        'requested_by' => $collector->id,
    ]);

    $this->actingAs(cancellationAdmin())
        ->patch(route('billing.payment-cancellations.approve', $request))
        ->assertRedirect();

    expect(Payment::count())->toBe(1)
        ->and($request->fresh()->status)->toBe(PaymentCancellationRequest::PENDING);
});

test('approving is refused once the commission was paid out', function () {
    $collector = User::factory()->create(['roles' => ['collector']]);
    $payment = cancellablePayment($collector);
    Commission::where('invoice_id', $payment->invoice_id)->update(['status' => 'paid']);
    $request = PaymentCancellationRequest::factory()->create(['payment_id' => $payment->id, 'requested_by' => $collector->id]);

    $this->actingAs(cancellationAdmin())
        ->withSession(['auth.password_confirmed_at' => time()])
        ->patch(route('billing.payment-cancellations.approve', $request))
        ->assertSessionHasErrors('payment');

    expect(Payment::count())->toBe(1)
        ->and($request->fresh()->status)->toBe(PaymentCancellationRequest::PENDING);
});

test('rejecting needs a note and keeps the payment', function () {
    Notification::fake();
    $collector = User::factory()->create(['roles' => ['collector']]);
    $request = PaymentCancellationRequest::factory()->create([
        'payment_id' => cancellablePayment($collector)->id,
        'requested_by' => $collector->id,
    ]);
    $admin = cancellationAdmin();

    $this->actingAs($admin)->patch(route('billing.payment-cancellations.reject', $request), ['note' => ''])
        ->assertSessionHasErrors('note');

    $this->actingAs($admin)->patch(route('billing.payment-cancellations.reject', $request), ['note' => 'Pelanggan memang bayar'])
        ->assertSessionHasNoErrors();

    expect($request->fresh())->status->toBe(PaymentCancellationRequest::REJECTED)->review_note->toBe('Pelanggan memang bayar')
        ->and(Payment::count())->toBe(1);

    Notification::assertSentTo($collector, PaymentCancellationReviewed::class);
});

test('the setoran page lists a collector\'s own requests and every request for an admin', function () {
    $collector = User::factory()->create(['roles' => ['collector']]);
    PaymentCancellationRequest::factory()->create([
        'payment_id' => cancellablePayment($collector)->id,
        'requested_by' => $collector->id,
    ]);
    PaymentCancellationRequest::factory()->create();

    $this->actingAs($collector)->get(route('collector.deposits.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('canRequestCancellation', true)
            ->where('canReviewCancellations', false)
            ->has('cancellationRequests', 1)
            ->where('cancellationRequests.0.deposit_status', 'held'));

    $this->actingAs(cancellationAdmin())->get(route('collector.deposits.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('canReviewCancellations', true)
            ->has('cancellationRequests', 2));
});
