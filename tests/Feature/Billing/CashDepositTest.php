<?php

use App\Models\CashDeposit;
use App\Models\Client;
use App\Models\Invoice;
use App\Models\Package;
use App\Models\Payment;
use App\Models\Sales;
use App\Models\User;
use App\Notifications\CashDepositReviewed;
use App\Notifications\CashDepositSubmitted;
use App\Services\BillingService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Storage::fake(CashDeposit::PROOF_DISK);
    $this->withoutVite();
});

/**
 * @param  list<int>  $paymentIds
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function depositPayload(array $paymentIds, float $total, array $overrides = []): array
{
    return [
        'payment_ids' => $paymentIds,
        'method' => 'transfer',
        'expected_total' => $total,
        'proof' => UploadedFile::fake()->image('bukti.jpg'),
        'notes' => 'BCA a.n. Andi',
        ...$overrides,
    ];
}

function createCashPayment(User $collector, float $amount, array $overrides = []): Payment
{
    $package = Package::create(['name' => 'Paket Setoran', 'price' => 100000, 'is_active' => true]);
    $client = Client::create([
        'sales_id' => Sales::factory()->create()->id,
        'package_id' => $package->id,
        'name' => 'Client Setoran',
        'status' => 'active',
        'billing_due_day' => 15,
        'joined_at' => now(),
    ]);
    $invoice = Invoice::create([
        'client_id' => $client->id,
        'period_month' => now()->month,
        'period_year' => now()->year,
        'amount' => $amount,
        'status' => 'paid',
        'due_date' => now()->toDateString(),
        'paid_at' => now(),
    ]);

    return Payment::create([
        'invoice_id' => $invoice->id,
        'collector_id' => $collector->id,
        'method' => 'cash',
        'amount' => $amount,
        'paid_at' => now(),
        ...$overrides,
    ]);
}

test('recap lists cash each collector has not handed over yet', function () {
    $collector = User::factory()->create(['roles' => ['collector'], 'name' => 'Kolektor A']);
    createCashPayment($collector, 100000);
    createCashPayment($collector, 50000);
    createCashPayment($collector, 70000, ['deposited_at' => now()]);

    $this->actingAs(User::factory()->create(['roles' => ['admin']]))
        ->get(route('collector.recap'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('collector/Recap')
            ->where('canReceiveDeposits', true)
            ->has('undeposited', 1)
            ->where('undeposited.0.collector_name', 'Kolektor A')
            ->where('undeposited.0.count', 2)
            ->where('undeposited.0.total', 150000)
        );
});

test('a collector only sees their own undeposited cash and cannot receive deposits', function () {
    $collector = User::factory()->create(['roles' => ['collector']]);
    $other = User::factory()->create(['roles' => ['collector']]);
    createCashPayment($collector, 100000);
    createCashPayment($other, 90000);

    $this->actingAs($collector)
        ->get(route('collector.recap'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('canReceiveDeposits', false)
            ->has('undeposited', 1)
            ->where('undeposited.0.total', 100000)
        );

    $this->actingAs($collector)
        ->post(route('billing.deposits.store', $collector), ['expected_total' => 100000])
        ->assertForbidden();
});

test('admin receiving a deposit stamps who received it and when', function () {
    $admin = User::factory()->create(['roles' => ['admin']]);
    $collector = User::factory()->create(['roles' => ['collector']]);
    $payment = createCashPayment($collector, 100000);
    $otherCollectorPayment = createCashPayment(User::factory()->create(['roles' => ['collector']]), 40000);

    $this->actingAs($admin)
        ->from(route('collector.recap'))
        ->post(route('billing.deposits.store', $collector), ['expected_total' => 100000])
        ->assertRedirect(route('collector.recap'));

    expect($payment->fresh()->deposited_at)->not->toBeNull();
    expect($payment->fresh()->deposit_received_by)->toBe($admin->id);
    expect($otherCollectorPayment->fresh()->deposited_at)->toBeNull();
});

test('a deposit is refused when the outstanding amount changed meanwhile', function () {
    $collector = User::factory()->create(['roles' => ['collector']]);
    $payment = createCashPayment($collector, 100000);
    createCashPayment($collector, 25000);

    $this->actingAs(User::factory()->create(['roles' => ['admin']]))
        ->post(route('billing.deposits.store', $collector), ['expected_total' => 100000])
        ->assertSessionHasErrors('expected_total');

    expect($payment->fresh()->deposited_at)->toBeNull();
});

test('a collector submits a setoran with a proof of transfer and the office is notified', function () {
    Notification::fake();
    $admin = User::factory()->create(['roles' => ['admin']]);
    $collector = User::factory()->create(['roles' => ['collector']]);
    $cash = createCashPayment($collector, 100000);
    $transfer = createCashPayment($collector, 50000, ['method' => 'transfer']);
    $kept = createCashPayment($collector, 30000);

    $this->actingAs($collector)
        ->post(route('collector.deposits.submit'), depositPayload([$cash->id, $transfer->id], 150000))
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    $deposit = CashDeposit::sole();

    expect($deposit->status)->toBe(CashDeposit::PENDING)
        ->and($deposit->amount)->toBe(150000.0)
        ->and($deposit->payments_count)->toBe(2)
        ->and($deposit->collector_id)->toBe($collector->id)
        ->and($cash->fresh()->cash_deposit_id)->toBe($deposit->id)
        ->and($transfer->fresh()->cash_deposit_id)->toBe($deposit->id)
        ->and($kept->fresh()->cash_deposit_id)->toBeNull()
        // Not received yet: still held until verified.
        ->and($cash->fresh()->deposited_at)->toBeNull();

    Storage::disk(CashDeposit::PROOF_DISK)->assertExists($deposit->proof_path);
    Notification::assertSentTo($admin, CashDepositSubmitted::class);
    Notification::assertNotSentTo($collector, CashDepositSubmitted::class);
});

test('a transfer setoran needs a proof, a cash one does not', function () {
    $collector = User::factory()->create(['roles' => ['collector']]);
    $payment = createCashPayment($collector, 100000);

    $this->actingAs($collector)
        ->post(route('collector.deposits.submit'), depositPayload([$payment->id], 100000, ['proof' => null]))
        ->assertSessionHasErrors('proof');

    $this->actingAs($collector)
        ->post(route('collector.deposits.submit'), depositPayload([$payment->id], 100000, ['proof' => null, 'method' => 'cash']))
        ->assertSessionHasNoErrors();

    expect(CashDeposit::sole()->method)->toBe('cash');
});

test('a collector cannot deposit payments of someone else or ones already in a setoran', function () {
    $collector = User::factory()->create(['roles' => ['collector']]);
    $other = createCashPayment(User::factory()->create(['roles' => ['collector']]), 100000);
    $own = createCashPayment($collector, 50000);

    $this->actingAs($collector)
        ->post(route('collector.deposits.submit'), depositPayload([$other->id], 100000))
        ->assertSessionHasErrors('payment_ids');

    $this->actingAs($collector)->post(route('collector.deposits.submit'), depositPayload([$own->id], 50000));

    $this->actingAs($collector)
        ->post(route('collector.deposits.submit'), depositPayload([$own->id], 50000))
        ->assertSessionHasErrors('payment_ids');

    expect(CashDeposit::count())->toBe(1)
        ->and($other->fresh()->cash_deposit_id)->toBeNull();
});

test('a setoran is refused when the total differs from the picked payments', function () {
    $collector = User::factory()->create(['roles' => ['collector']]);
    $payment = createCashPayment($collector, 100000);

    $this->actingAs($collector)
        ->post(route('collector.deposits.submit'), depositPayload([$payment->id], 90000))
        ->assertSessionHasErrors('payment_ids');

    expect(CashDeposit::count())->toBe(0)
        ->and(Storage::disk(CashDeposit::PROOF_DISK)->allFiles())->toBe([]);
});

test('approving a setoran marks its payments received and tells the collector', function () {
    Notification::fake();
    $admin = User::factory()->create(['roles' => ['admin']]);
    $collector = User::factory()->create(['roles' => ['collector']]);
    $payment = createCashPayment($collector, 100000);
    $this->actingAs($collector)->post(route('collector.deposits.submit'), depositPayload([$payment->id], 100000));
    $deposit = CashDeposit::sole();

    $this->actingAs($admin)
        ->patch(route('collector.deposits.approve', $deposit))
        ->assertSessionHasNoErrors();

    expect($deposit->fresh()->status)->toBe(CashDeposit::APPROVED)
        ->and($deposit->fresh()->reviewed_by)->toBe($admin->id)
        ->and($payment->fresh()->deposited_at)->not->toBeNull()
        ->and($payment->fresh()->deposit_received_by)->toBe($admin->id);

    Notification::assertSentTo($collector, CashDepositReviewed::class);

    // A second click changes nothing.
    $this->actingAs($admin)
        ->patch(route('collector.deposits.approve', $deposit))
        ->assertSessionHasErrors('deposit');
});

test('rejecting a setoran gives the payments back to the collector with the reason', function () {
    Notification::fake();
    $admin = User::factory()->create(['roles' => ['admin']]);
    $collector = User::factory()->create(['roles' => ['collector']]);
    $payment = createCashPayment($collector, 100000);
    $this->actingAs($collector)->post(route('collector.deposits.submit'), depositPayload([$payment->id], 100000));
    $deposit = CashDeposit::sole();

    $this->actingAs($admin)
        ->patch(route('collector.deposits.reject', $deposit), ['reason' => ''])
        ->assertSessionHasErrors('reason');

    $this->actingAs($admin)
        ->patch(route('collector.deposits.reject', $deposit), ['reason' => 'Dana belum masuk'])
        ->assertSessionHasNoErrors();

    expect($deposit->fresh()->status)->toBe(CashDeposit::REJECTED)
        ->and($deposit->fresh()->review_note)->toBe('Dana belum masuk')
        ->and($payment->fresh()->cash_deposit_id)->toBeNull()
        ->and($payment->fresh()->deposited_at)->toBeNull();

    Notification::assertSentTo($collector, CashDepositReviewed::class);

    // It can be deposited again.
    $this->actingAs($collector)
        ->post(route('collector.deposits.submit'), depositPayload([$payment->id], 100000))
        ->assertSessionHasNoErrors();
});

test('a collector cannot verify a setoran', function () {
    $collector = User::factory()->create(['roles' => ['collector']]);
    $deposit = CashDeposit::factory()->create(['collector_id' => $collector->id]);

    $this->actingAs($collector)->patch(route('collector.deposits.approve', $deposit))->assertForbidden();
    $this->actingAs($collector)->patch(route('collector.deposits.reject', $deposit), ['reason' => 'x'])->assertForbidden();
});

test('a collector can cancel only their own pending setoran', function () {
    $collector = User::factory()->create(['roles' => ['collector']]);
    $payment = createCashPayment($collector, 100000);
    $this->actingAs($collector)->post(route('collector.deposits.submit'), depositPayload([$payment->id], 100000));
    $deposit = CashDeposit::sole();

    $this->actingAs(User::factory()->create(['roles' => ['collector']]))
        ->delete(route('collector.deposits.cancel', $deposit))
        ->assertForbidden();

    $this->actingAs($collector)
        ->delete(route('collector.deposits.cancel', $deposit))
        ->assertSessionHasNoErrors();

    expect(CashDeposit::count())->toBe(0)
        ->and($payment->fresh()->cash_deposit_id)->toBeNull()
        ->and(Storage::disk(CashDeposit::PROOF_DISK)->allFiles())->toBe([]);
});

test('the proof is visible to its collector and the office only', function () {
    $collector = User::factory()->create(['roles' => ['collector']]);
    $payment = createCashPayment($collector, 100000);
    $this->actingAs($collector)->post(route('collector.deposits.submit'), depositPayload([$payment->id], 100000));
    $deposit = CashDeposit::sole();

    $this->actingAs($collector)->get(route('collector.deposits.proof', $deposit))->assertOk();
    $this->actingAs(User::factory()->create(['roles' => ['admin']]))->get(route('collector.deposits.proof', $deposit))->assertOk();
    $this->actingAs(User::factory()->create(['roles' => ['collector']]))->get(route('collector.deposits.proof', $deposit))->assertForbidden();
});

test('the office sees what every collector holds, split by waiting for verification', function () {
    $andi = User::factory()->create(['roles' => ['collector'], 'name' => 'Andi']);
    $budi = User::factory()->create(['roles' => ['collector'], 'name' => 'Budi']);
    $inDeposit = createCashPayment($andi, 100000);
    createCashPayment($andi, 50000, ['method' => 'transfer']);
    createCashPayment($budi, 20000);
    createCashPayment($budi, 999000, ['is_history' => true]);
    $this->actingAs($andi)->post(route('collector.deposits.submit'), depositPayload([$inDeposit->id], 100000));

    $this->actingAs(User::factory()->create(['roles' => ['admin']]))
        ->get(route('collector.deposits.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('collector/Deposits')
            ->where('canReview', true)
            ->has('balances', 2)
            ->where('balances.0.collector_name', 'Andi')
            ->where('balances.0.available', 50000)
            ->where('balances.0.pending', 100000)
            ->where('balances.0.total', 150000)
            ->where('balances.1.collector_name', 'Budi')
            ->where('balances.1.total', 20000)
            ->has('pending', 1)
            ->where('pending.0.payments_count', 1)
        );
});

test('a collector sees only their own balance and setoran', function () {
    $collector = User::factory()->create(['roles' => ['collector']]);
    $payment = createCashPayment($collector, 100000);
    createCashPayment($collector, 40000, ['method' => 'transfer']);
    CashDeposit::factory()->create();
    $this->actingAs($collector)->post(route('collector.deposits.submit'), depositPayload([$payment->id], 100000));

    $this->actingAs($collector)
        ->get(route('collector.deposits.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('canReview', false)
            ->where('canSubmit', true)
            ->where('balances', [])
            ->where('myBalance.available', 40000)
            ->where('myBalance.pending', 100000)
            ->has('myPayments', 1)
            ->has('pending', 1)
        );
});

test('a user without setoran access cannot open the page', function () {
    $this->actingAs(User::factory()->create(['roles' => []]))
        ->get(route('collector.deposits.index'))
        ->assertForbidden();
});

test('receiving cash in person skips payments already in a pending setoran', function () {
    $admin = User::factory()->create(['roles' => ['admin']]);
    $collector = User::factory()->create(['roles' => ['collector']]);
    $inDeposit = createCashPayment($collector, 100000);
    $loose = createCashPayment($collector, 30000);
    $this->actingAs($collector)->post(route('collector.deposits.submit'), depositPayload([$inDeposit->id], 100000));

    $this->actingAs($admin)
        ->post(route('billing.deposits.store', $collector), ['expected_total' => 30000])
        ->assertSessionHasNoErrors();

    $received = CashDeposit::where('status', CashDeposit::APPROVED)->sole();

    expect($received->method)->toBe('cash')
        ->and($received->amount)->toBe(30000.0)
        ->and($loose->fresh()->deposited_at)->not->toBeNull()
        ->and($inDeposit->fresh()->deposited_at)->toBeNull();
});

test('deleting a payment in a pending setoran re-totals it, and withdraws it once empty', function () {
    $collector = User::factory()->create(['roles' => ['collector']]);
    $first = createCashPayment($collector, 100000);
    $second = createCashPayment($collector, 50000);
    $this->actingAs($collector)->post(route('collector.deposits.submit'), depositPayload([$first->id, $second->id], 150000));
    $deposit = CashDeposit::sole();

    app(BillingService::class)->deletePayment($first->fresh());

    expect($deposit->fresh())
        ->amount->toBe(50000.0)
        ->payments_count->toBe(1)
        ->status->toBe(CashDeposit::PENDING);

    app(BillingService::class)->deletePayment($second->fresh());

    expect(CashDeposit::count())->toBe(0)
        ->and(Storage::disk(CashDeposit::PROOF_DISK)->allFiles())->toBe([]);
});

test('an admin can correct the amount of a payment already handed in, and its setoran follows', function () {
    $collector = User::factory()->create(['roles' => ['collector']]);
    $payment = createCashPayment($collector, 100000);
    $deposit = CashDeposit::factory()->approved()->create(['collector_id' => $collector->id, 'amount' => 100000]);
    $payment->update(['cash_deposit_id' => $deposit->id, 'deposited_at' => now()]);

    app(BillingService::class)->updatePayment($payment->fresh(), [
        'method' => 'cash',
        'collector_id' => $collector->id,
        'reference' => null,
        'paid_at' => now()->toDateString(),
        'amount' => 60000,
    ]);

    expect($payment->fresh()->amount)->toBe(60000.0)
        ->and($payment->invoice->fresh()->status)->toBe('unpaid')
        ->and($deposit->fresh()->amount)->toBe(60000.0)
        ->and($deposit->fresh()->status)->toBe(CashDeposit::APPROVED);
});

test('the collector of a payment inside a setoran cannot be swapped', function () {
    $collector = User::factory()->create(['roles' => ['collector']]);
    $payment = createCashPayment($collector, 100000);
    $this->actingAs($collector)->post(route('collector.deposits.submit'), depositPayload([$payment->id], 100000));

    expect(fn () => app(BillingService::class)->updatePayment($payment->fresh(), [
        'method' => 'cash',
        'collector_id' => User::factory()->create()->id,
        'reference' => null,
        'paid_at' => now()->toDateString(),
    ]))->toThrow(ValidationException::class);
});
