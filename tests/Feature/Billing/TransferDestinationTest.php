<?php

use App\Models\Payment;
use App\Models\PaymentAccount;
use App\Models\Sales;
use App\Models\User;
use App\Services\BillingService;
use App\Services\CashDepositService;
use Illuminate\Validation\ValidationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake(Payment::PROOF_DISK);
});

/**
 * @return array<string, mixed>
 */
function transferPayload(string $heldBy, float $amount, int $invoiceId, User $collector): array
{
    $account = $heldBy === 'admin'
        ? PaymentAccount::factory()->create()
        : PaymentAccount::factory()->forCollector($collector)->create();

    return [
        'items' => [['invoice_id' => $invoiceId, 'amount' => $amount]],
        'method' => 'transfer',
        'payment_account_id' => $account->id,
        'proof' => UploadedFile::fake()->image('bukti.jpg'),
    ];
}

test('a transfer to an admin account is not held by the collector and cannot be deposited', function () {
    $collector = User::factory()->create(['roles' => ['collector']]);
    $invoice = createInvoiceForSales(Sales::factory()->create(), collector: $collector);

    $this->actingAs($collector)
        ->post(route('billing.invoices.pay-cash', $invoice), transferPayload('admin', 100000, $invoice->id, $collector))
        ->assertRedirect();

    $payment = $invoice->payments()->sole();

    expect($invoice->fresh()->status)->toBe('paid')
        ->and($payment->held_by)->toBe('admin')
        ->and($payment->collector_id)->toBe($collector->id)
        ->and(Payment::query()->undepositedCash()->count())->toBe(0)
        ->and(app(CashDepositService::class)->balancesByCollector())->toBe([]);

    expect(fn () => app(CashDepositService::class)->submit($collector, [$payment->id], 'transfer', 100000, null, null))
        ->toThrow(ValidationException::class);

    Storage::disk(Payment::PROOF_DISK)->assertExists($payment->getRawOriginal('transfer_proof_path'));
});

test('a collector hands in only cash and own-account transfers, yet every payment settles its invoice', function () {
    $sales = Sales::factory()->create();
    $collector = User::factory()->create(['roles' => ['collector']]);

    $rows = [
        ['cash', null, 100000.0],
        ['transfer', 'collector', 150000.0],
        ['transfer', 'admin', 200000.0],
    ];

    foreach ($rows as $index => [$method, $heldBy, $amount]) {
        $invoice = createInvoiceForSales($sales, ['period_month' => $index + 1, 'amount' => $amount], $collector);

        $payload = $heldBy
            ? transferPayload($heldBy, $amount, $invoice->id, $collector)
            : ['items' => [['invoice_id' => $invoice->id, 'amount' => $amount]], 'method' => 'cash'];

        $this->actingAs($collector)->post(route('billing.invoices.pay-cash', $invoice), $payload)->assertRedirect();

        expect($invoice->fresh()->status)->toBe('paid');
    }

    expect(app(CashDepositService::class)->balancesByCollector()[$collector->id]['available'])->toBe(250000.0)
        ->and(Payment::query()->count())->toBe(3);
});

test('a transfer needs the destination account and its proof', function () {
    $collector = User::factory()->create(['roles' => ['collector']]);
    $invoice = createInvoiceForSales(Sales::factory()->create(), collector: $collector);

    $this->actingAs($collector)
        ->post(route('billing.invoices.pay-cash', $invoice), [
            'items' => [['invoice_id' => $invoice->id, 'amount' => 100000]],
            'method' => 'transfer',
        ])
        ->assertSessionHasErrors(['payment_account_id', 'proof']);

    expect($invoice->payments()->count())->toBe(0);
});

test('cash ignores account details and always stays with the collector', function () {
    $collector = User::factory()->create(['roles' => ['collector']]);
    $invoice = createInvoiceForSales(Sales::factory()->create(), collector: $collector);

    $this->actingAs($collector)
        ->post(route('billing.invoices.pay-cash', $invoice), [
            'items' => [['invoice_id' => $invoice->id, 'amount' => 100000]],
            'method' => 'cash',
            'payment_account_id' => PaymentAccount::factory()->create()->id,
        ])
        ->assertRedirect();

    $payment = $invoice->payments()->sole();

    expect($payment->held_by)->toBe('collector')
        ->and($payment->payment_account_id)->toBeNull()
        ->and($payment->transfer_bank)->toBeNull()
        ->and($payment->has_transfer_proof)->toBeFalse();
});

test('the proof of transfer is only visible to its collector and payment managers', function () {
    $collector = User::factory()->create(['roles' => ['collector']]);
    $otherCollector = User::factory()->create(['roles' => ['collector']]);
    $invoice = createInvoiceForSales(Sales::factory()->create(), collector: $collector);

    $this->actingAs($collector)->post(route('billing.invoices.pay-cash', $invoice), transferPayload('admin', 100000, $invoice->id, $collector));

    $payment = $invoice->payments()->sole();

    $this->actingAs($collector)->get(route('billing.payments.proof', $payment))->assertOk();
    $this->actingAs($otherCollector)->get(route('billing.payments.proof', $payment))->assertForbidden();
});

test('deleting a payment removes its proof of transfer', function () {
    $collector = User::factory()->create(['roles' => ['collector']]);
    $invoice = createInvoiceForSales(Sales::factory()->create(), collector: $collector);

    $this->actingAs($collector)->post(route('billing.invoices.pay-cash', $invoice), transferPayload('admin', 100000, $invoice->id, $collector));

    $payment = $invoice->payments()->sole();
    $path = $payment->getRawOriginal('transfer_proof_path');

    app(BillingService::class)->deletePayment($payment);

    Storage::disk(Payment::PROOF_DISK)->assertMissing($path);
});

test('the admin account flag on a collector is shared with the page as the dialog default', function () {
    $collector = User::factory()->create(['roles' => ['collector'], 'uses_admin_account' => true]);

    $this->withoutVite()
        ->actingAs($collector)
        ->get(route('collector.index'))
        ->assertInertia(fn ($page) => $page->where('auth.user.uses_admin_account', true));
});

test('a payment keeps a copy of the picked account, so editing the account never rewrites history', function () {
    $collector = User::factory()->create(['roles' => ['collector']]);
    $invoice = createInvoiceForSales(Sales::factory()->create(), collector: $collector);
    $payload = transferPayload('admin', 100000, $invoice->id, $collector);

    $this->actingAs($collector)->post(route('billing.invoices.pay-cash', $invoice), $payload)->assertRedirect();

    $account = PaymentAccount::findOrFail($payload['payment_account_id']);
    $payment = $invoice->payments()->sole();
    $account->update(['bank' => 'Bank Baru', 'account_name' => 'Nama Baru']);

    expect($payment->fresh()->payment_account_id)->toBe($account->id)
        ->and($payment->fresh()->transfer_bank)->not->toBe('Bank Baru')
        ->and($payment->fresh()->transfer_account_name)->not->toBe('Nama Baru');
});

test('a collector cannot use another collectors account, nor an inactive one', function () {
    $collector = User::factory()->create(['roles' => ['collector']]);
    $other = User::factory()->create(['roles' => ['collector']]);
    $invoice = createInvoiceForSales(Sales::factory()->create(), collector: $collector);

    foreach ([
        PaymentAccount::factory()->forCollector($other)->create(),
        PaymentAccount::factory()->create(['is_active' => false]),
    ] as $account) {
        $this->actingAs($collector)
            ->post(route('billing.invoices.pay-cash', $invoice), [
                ...transferPayload('admin', 100000, $invoice->id, $collector),
                'payment_account_id' => $account->id,
            ])
            ->assertSessionHasErrors('payment_account_id');
    }

    expect($invoice->payments()->count())->toBe(0);
});

test('a new account is saved with the payment and can be picked next time', function () {
    $collector = User::factory()->create(['roles' => ['collector']]);
    $invoice = createInvoiceForSales(Sales::factory()->create(), collector: $collector);

    $this->actingAs($collector)
        ->post(route('billing.invoices.pay-cash', $invoice), [
            'items' => [['invoice_id' => $invoice->id, 'amount' => 100000]],
            'method' => 'transfer',
            'new_account' => ['bank' => 'BRI', 'account_number' => '999', 'account_name' => 'Andi'],
            'proof' => UploadedFile::fake()->image('bukti.jpg'),
        ])
        ->assertRedirect();

    $account = PaymentAccount::sole();

    expect($account->owner_type)->toBe('collector')
        ->and($account->user_id)->toBe($collector->id)
        ->and($invoice->payments()->sole()->payment_account_id)->toBe($account->id);

    $this->withoutVite()->actingAs($collector)->get(route('collector.index'))
        ->assertInertia(fn ($page) => $page
            ->where('paymentAccounts.items.0.account_name', 'Andi')
            ->where('paymentAccounts.default_id', $account->id));
});

test('only someone who manages payments can add an account of the office', function () {
    $collector = User::factory()->create(['roles' => ['collector']]);
    $invoice = createInvoiceForSales(Sales::factory()->create(), collector: $collector);

    $this->actingAs($collector)
        ->post(route('billing.invoices.pay-cash', $invoice), [
            'items' => [['invoice_id' => $invoice->id, 'amount' => 100000]],
            'method' => 'transfer',
            'new_account' => ['owner_type' => 'admin', 'bank' => 'BRI', 'account_number' => '999', 'account_name' => 'Andi'],
            'proof' => UploadedFile::fake()->image('bukti.jpg'),
        ])
        ->assertSessionHasErrors('new_account.owner_type');

    expect(PaymentAccount::count())->toBe(0);
});
