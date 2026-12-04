<?php

use App\Models\Client;
use App\Models\CollectorList;
use App\Models\Commission;
use App\Models\Invoice;
use App\Models\Package;
use App\Models\Payment;
use App\Models\PaymentAccount;
use App\Models\Sales;
use App\Models\SalesCommissionRule;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

function createInvoiceForSales(Sales $sales, array $overrides = [], ?User $collector = null): Invoice
{
    $package = Package::create([
        'name' => 'Paket Test',
        'price' => 100000,
        'is_active' => true,
    ]);

    $client = Client::create([
        'sales_id' => $sales->id,
        'package_id' => $package->id,
        'name' => 'Client Test',
        'status' => 'active',
        'billing_due_day' => 15,
        'joined_at' => now(),
    ]);

    if ($collector) {
        $list = CollectorList::create(['name' => 'List Test', 'collector_id' => $collector->id]);
        $client->update(['collector_list_id' => $list->id]);
    }

    return Invoice::create(array_merge([
        'client_id' => $client->id,
        'period_month' => 8,
        'period_year' => 2026,
        'amount' => 100000,
        'status' => 'unpaid',
        'due_date' => now(),
    ], $overrides));
}

test('guests cannot record a cash payment', function () {
    $sales = Sales::factory()->create();
    $invoice = createInvoiceForSales($sales);

    $this->post(route('billing.invoices.pay-cash', $invoice))
        ->assertRedirect(route('login'));
});

test('recording a cash payment marks the invoice paid and creates a payment row', function () {
    $sales = Sales::factory()->create();
    $collector = User::factory()->create(['roles' => ['collector']]);
    $invoice = createInvoiceForSales($sales, collector: $collector);

    $this->actingAs($collector)
        ->post(route('billing.invoices.pay-cash', $invoice), [
            'items' => [['invoice_id' => $invoice->id, 'amount' => 100000]],
            'reference' => 'Lunas di tempat',
        ])
        ->assertRedirect();

    $invoice->refresh();

    expect($invoice->status)->toBe('paid')
        ->and($invoice->paid_at)->not->toBeNull();

    $payment = $invoice->payments()->sole();

    expect($payment->method)->toBe('cash')
        ->and($payment->amount)->toBe(100000.0)
        ->and($payment->collector_id)->toBe($collector->id)
        ->and($payment->reference)->toBe('Lunas di tempat');
});

/**
 * @return array<string, mixed>
 */
function transferFields(string $heldBy, User $collector): array
{
    $account = $heldBy === 'admin'
        ? PaymentAccount::factory()->create(['account_name' => 'Ibu Alfan'])
        : PaymentAccount::factory()->forCollector($collector)->create(['account_name' => 'Ibu Alfan']);

    return [
        'payment_account_id' => $account->id,
        'proof' => UploadedFile::fake()->image('bukti.jpg'),
    ];
}

test('a collector can record a client transfer into their own account, held until deposited', function () {
    Storage::fake(Payment::PROOF_DISK);
    $sales = Sales::factory()->create();
    $collector = User::factory()->create(['roles' => ['collector']]);
    $invoice = createInvoiceForSales($sales, collector: $collector);

    $this->actingAs($collector)
        ->post(route('billing.invoices.pay-cash', $invoice), [
            'items' => [['invoice_id' => $invoice->id, 'amount' => 100000]],
            'method' => 'transfer',
            ...transferFields('collector', $collector),
        ])
        ->assertRedirect();

    $payment = $invoice->payments()->sole();

    expect($invoice->fresh()->status)->toBe('paid')
        ->and($payment->method)->toBe('transfer')
        ->and($payment->held_by)->toBe('collector')
        ->and($payment->transfer_account_name)->toBe('Ibu Alfan')
        ->and($payment->has_transfer_proof)->toBeTrue()
        ->and($payment->collector_id)->toBe($collector->id)
        ->and(Payment::query()->undepositedCash()->whereKey($payment->id)->exists())->toBeTrue();
});

test('a collector payment only accepts cash or transfer', function () {
    $sales = Sales::factory()->create();
    $collector = User::factory()->create(['roles' => ['collector']]);
    $invoice = createInvoiceForSales($sales, collector: $collector);

    $this->actingAs($collector)
        ->post(route('billing.invoices.pay-cash', $invoice), [
            'items' => [['invoice_id' => $invoice->id, 'amount' => 100000]],
            'method' => 'midtrans',
        ])
        ->assertSessionHasErrors('method');

    expect($invoice->payments()->count())->toBe(0);
});

test('a user assigned the collection task can record a cash payment regardless of their role', function () {
    $sales = Sales::factory()->create();
    $salesUser = User::factory()->create(['roles' => ['sales']]);
    $invoice = createInvoiceForSales($sales, collector: $salesUser);

    $this->actingAs($salesUser)
        ->post(route('billing.invoices.pay-cash', $invoice), [
            'items' => [['invoice_id' => $invoice->id, 'amount' => 100000]],
        ])
        ->assertRedirect();

    expect($invoice->fresh()->status)->toBe('paid');
});

test('a collector cannot record a cash payment on an invoice assigned to someone else', function () {
    $sales = Sales::factory()->create();
    $otherCollector = User::factory()->create(['roles' => ['collector']]);
    $invoice = createInvoiceForSales($sales, collector: $otherCollector);

    $collector = User::factory()->create(['roles' => ['collector']]);

    $this->actingAs($collector)
        ->post(route('billing.invoices.pay-cash', $invoice), [
            'items' => [['invoice_id' => $invoice->id, 'amount' => 100000]],
        ])
        ->assertForbidden();

    expect($invoice->fresh()->status)->toBe('unpaid');
});

test('a collector cannot record a cash payment on an unassigned invoice', function () {
    $sales = Sales::factory()->create();
    $invoice = createInvoiceForSales($sales);
    $collector = User::factory()->create(['roles' => ['collector']]);

    $this->actingAs($collector)
        ->post(route('billing.invoices.pay-cash', $invoice), [
            'items' => [['invoice_id' => $invoice->id, 'amount' => 100000]],
        ])
        ->assertForbidden();
});

test('an admin can record a cash payment on any invoice regardless of assignment', function () {
    $sales = Sales::factory()->create();
    $invoice = createInvoiceForSales($sales);

    $this->actingAs(User::factory()->create(['roles' => ['admin']]))
        ->post(route('billing.invoices.pay-cash', $invoice), [
            'items' => [['invoice_id' => $invoice->id, 'amount' => 100000]],
        ])
        ->assertRedirect();

    expect($invoice->fresh()->status)->toBe('paid');
});

test('a cash payment credits the monthly commission for the closing sales', function () {
    $sales = Sales::factory()->create();
    SalesCommissionRule::create([
        'sales_id' => $sales->id,
        'type' => 'self',
        'first_join_amount' => 0,
        'monthly_amount' => 15000,
    ]);

    $collector = User::factory()->create(['roles' => ['collector']]);
    $invoice = createInvoiceForSales($sales, collector: $collector);

    $this->actingAs($collector)->post(route('billing.invoices.pay-cash', $invoice), [
        'items' => [['invoice_id' => $invoice->id, 'amount' => 100000]],
    ]);

    $commission = Commission::sole();

    expect($commission->sales_id)->toBe($sales->id)
        ->and($commission->type)->toBe('monthly')
        ->and($commission->amount)->toBe(15000.0)
        ->and($commission->invoice_id)->toBe($invoice->id);
});

test('a cash payment for a referral also credits the parent sales referral commission', function () {
    $kepala = Sales::factory()->create();
    $referral = Sales::factory()->referralOf($kepala)->create();

    SalesCommissionRule::create([
        'sales_id' => $referral->id,
        'type' => 'self',
        'first_join_amount' => 0,
        'monthly_amount' => 10000,
    ]);
    // The kepala keeps what's left of their own rate: 15.000 - 10.000.
    SalesCommissionRule::create([
        'sales_id' => $kepala->id,
        'type' => 'self',
        'first_join_amount' => 0,
        'monthly_amount' => 15000,
    ]);

    $collector = User::factory()->create(['roles' => ['collector']]);
    $invoice = createInvoiceForSales($referral, collector: $collector);

    $this->actingAs($collector)->post(route('billing.invoices.pay-cash', $invoice), [
        'items' => [['invoice_id' => $invoice->id, 'amount' => 100000]],
    ]);

    expect(Commission::count())->toBe(2);

    $referralCommission = Commission::where('sales_id', $referral->id)->sole();
    $kepalaCommission = Commission::where('sales_id', $kepala->id)->sole();

    expect($referralCommission->amount)->toBe(10000.0)
        ->and($kepalaCommission->amount)->toBe(5000.0)
        ->and($kepalaCommission->type)->toBe('monthly');
});

test('a sales whose monthly commission starts from the second payment only gets first join on the first payment', function () {
    // Deal: Rp100.000 package, Rp100.000 first-join fee, Rp5.000 monthly
    // starting from the client's second payment.
    $sales = Sales::factory()->create();
    SalesCommissionRule::create([
        'sales_id' => $sales->id,
        'type' => 'self',
        'first_join_amount' => 100000,
        'monthly_amount' => 5000,
        'monthly_from_second_payment' => true,
    ]);

    $collector = User::factory()->create(['roles' => ['collector']]);
    $firstInvoice = createInvoiceForSales($sales, collector: $collector);

    $this->actingAs($collector)->post(route('billing.invoices.pay-cash', $firstInvoice), [
        'items' => [['invoice_id' => $firstInvoice->id, 'amount' => 100000]],
    ]);

    $firstJoin = Commission::sole();

    expect($firstJoin->type)->toBe('first_join')
        ->and($firstJoin->amount)->toBe(100000.0);

    $secondInvoice = Invoice::create([
        'client_id' => $firstInvoice->client_id,
        'period_month' => 9,
        'period_year' => 2026,
        'amount' => 100000,
        'status' => 'unpaid',
        'due_date' => now(),
    ]);

    $this->actingAs($collector)->post(route('billing.invoices.pay-cash', $secondInvoice), [
        'items' => [['invoice_id' => $secondInvoice->id, 'amount' => 100000]],
    ]);

    $monthly = Commission::where('type', 'monthly')->sole();

    expect($monthly->amount)->toBe(5000.0)
        ->and($monthly->invoice_id)->toBe($secondInvoice->id)
        ->and(Commission::sum('amount'))->toEqual(105000);
});

test('the second-payment option applies per rule: the kepala keeps their whole monthly rate on the first payment', function () {
    $kepala = Sales::factory()->create();
    $referral = Sales::factory()->referralOf($kepala)->create();

    SalesCommissionRule::create([
        'sales_id' => $referral->id,
        'type' => 'self',
        'first_join_amount' => 100000,
        'monthly_amount' => 5000,
        'monthly_from_second_payment' => true,
    ]);
    SalesCommissionRule::create([
        'sales_id' => $kepala->id,
        'type' => 'self',
        'first_join_amount' => 100000,
        'monthly_amount' => 7000,
    ]);

    $collector = User::factory()->create(['roles' => ['collector']]);
    $invoice = createInvoiceForSales($referral, collector: $collector);

    $this->actingAs($collector)->post(route('billing.invoices.pay-cash', $invoice), [
        'items' => [['invoice_id' => $invoice->id, 'amount' => 100000]],
    ]);

    expect(Commission::where('sales_id', $referral->id)->where('type', 'monthly')->exists())->toBeFalse()
        ->and(Commission::where('sales_id', $kepala->id)->where('type', 'monthly')->value('amount'))->toBe(7000.0)
        // Same first-join rate as the kepala: nothing left over for them.
        ->and(Commission::where('sales_id', $kepala->id)->where('type', 'first_join')->exists())->toBeFalse();
});

test('creating a client does not credit any first-join commission yet', function () {
    $sales = Sales::factory()->create();
    SalesCommissionRule::create([
        'sales_id' => $sales->id,
        'type' => 'self',
        'first_join_amount' => 50000,
        'monthly_amount' => 15000,
    ]);

    $package = Package::create(['name' => 'Paket Test', 'price' => 100000, 'is_active' => true]);

    Client::create([
        'sales_id' => $sales->id,
        'package_id' => $package->id,
        'name' => 'Client Baru',
        'status' => 'active',
        'billing_due_day' => 15,
        'joined_at' => now(),
    ]);

    expect(Commission::count())->toBe(0);
});

test('paying a client first invoice credits the first-join commission, postpaid', function () {
    $sales = Sales::factory()->create();
    SalesCommissionRule::create([
        'sales_id' => $sales->id,
        'type' => 'self',
        'first_join_amount' => 50000,
        'monthly_amount' => 15000,
    ]);

    $collector = User::factory()->create(['roles' => ['collector']]);
    $invoice = createInvoiceForSales($sales, collector: $collector);

    // Not credited while the first invoice is still unpaid.
    expect(Commission::where('type', 'first_join')->count())->toBe(0);

    $this->actingAs($collector)->post(route('billing.invoices.pay-cash', $invoice), [
        'items' => [['invoice_id' => $invoice->id, 'amount' => 100000]],
    ]);

    $firstJoin = Commission::where('type', 'first_join')->sole();

    expect($firstJoin->sales_id)->toBe($sales->id)
        ->and($firstJoin->client_id)->toBe($invoice->client_id)
        ->and($firstJoin->amount)->toBe(50000.0)
        ->and(Commission::where('type', 'monthly')->count())->toBe(1);
});

test('paying a second invoice for the same client does not credit first-join again', function () {
    $sales = Sales::factory()->create();
    SalesCommissionRule::create([
        'sales_id' => $sales->id,
        'type' => 'self',
        'first_join_amount' => 50000,
        'monthly_amount' => 15000,
    ]);

    $collector = User::factory()->create(['roles' => ['collector']]);
    $firstInvoice = createInvoiceForSales($sales, collector: $collector);

    $secondInvoice = Invoice::create([
        'client_id' => $firstInvoice->client_id,
        'period_month' => 9,
        'period_year' => 2026,
        'amount' => 100000,
        'status' => 'unpaid',
        'due_date' => now(),
    ]);

    $this->actingAs($collector)->post(route('billing.invoices.pay-cash', $firstInvoice), [
        'items' => [['invoice_id' => $firstInvoice->id, 'amount' => 100000]],
    ]);
    $this->actingAs($collector)->post(route('billing.invoices.pay-cash', $secondInvoice), [
        'items' => [['invoice_id' => $secondInvoice->id, 'amount' => 100000]],
    ]);

    expect(Commission::where('type', 'first_join')->count())->toBe(1)
        ->and(Commission::where('type', 'monthly')->count())->toBe(2);
});

test('a partial cash payment leaves the invoice unpaid instead of marking it paid', function () {
    $sales = Sales::factory()->create();
    $collector = User::factory()->create(['roles' => ['collector']]);
    $invoice = createInvoiceForSales($sales, collector: $collector);

    $this->actingAs($collector)
        ->post(route('billing.invoices.pay-cash', $invoice), [
            'items' => [['invoice_id' => $invoice->id, 'amount' => 40000]],
        ])
        ->assertRedirect();

    $invoice->refresh();

    expect($invoice->status)->toBe('unpaid')
        ->and($invoice->paid_at)->toBeNull()
        ->and($invoice->payments()->sole()->amount)->toBe(40000.0);
});

test('a second cash payment that completes the remaining balance finally marks the invoice paid', function () {
    $sales = Sales::factory()->create();
    $collector = User::factory()->create(['roles' => ['collector']]);
    $invoice = createInvoiceForSales($sales, collector: $collector);

    $this->actingAs($collector)->post(route('billing.invoices.pay-cash', $invoice), [
        'items' => [['invoice_id' => $invoice->id, 'amount' => 40000]],
    ]);

    $this->actingAs($collector)->post(route('billing.invoices.pay-cash', $invoice), [
        'items' => [['invoice_id' => $invoice->id, 'amount' => 60000]],
    ]);

    $invoice->refresh();

    expect($invoice->status)->toBe('paid')
        ->and($invoice->payments()->count())->toBe(2);
});

test('paying an arrears invoice and a brand new future period in one batch settles both', function () {
    $sales = Sales::factory()->create();
    $collector = User::factory()->create(['roles' => ['collector']]);

    $package = Package::create(['name' => 'Paket Test', 'price' => 100000, 'is_active' => true]);
    $client = Client::create([
        'sales_id' => $sales->id,
        'package_id' => $package->id,
        'name' => 'Client Test',
        'status' => 'active',
        'billing_due_day' => 15,
        'joined_at' => now(),
    ]);
    $list = CollectorList::create(['name' => 'List Test', 'collector_id' => $collector->id]);
    $client->update(['collector_list_id' => $list->id]);

    $arrears = Invoice::create([
        'client_id' => $client->id,
        'period_month' => 7,
        'period_year' => 2026,
        'amount' => 100000,
        'status' => 'unpaid',
        'due_date' => now(),
    ]);
    $current = Invoice::create([
        'client_id' => $client->id,
        'period_month' => 8,
        'period_year' => 2026,
        'amount' => 100000,
        'status' => 'unpaid',
        'due_date' => now(),
    ]);

    $this->actingAs($collector)
        ->post(route('billing.invoices.pay-cash', $current), [
            'items' => [
                ['invoice_id' => $arrears->id, 'amount' => 100000],
                ['invoice_id' => $current->id, 'amount' => 100000],
                ['period_month' => 9, 'period_year' => 2026, 'amount' => 100000],
            ],
        ])
        ->assertRedirect();

    expect($arrears->fresh()->status)->toBe('paid')
        ->and($current->fresh()->status)->toBe('paid');

    $future = Invoice::where('client_id', $current->client_id)
        ->where('period_month', 9)
        ->where('period_year', 2026)
        ->sole();

    expect($future->status)->toBe('paid')
        ->and($future->amount)->toBe(100000.0);
});

test('submitting the same cash payment twice does not record the money twice', function () {
    $sales = Sales::factory()->create();
    $collector = User::factory()->create(['roles' => ['collector']]);
    $invoice = createInvoiceForSales($sales, collector: $collector);
    $payload = ['items' => [['invoice_id' => $invoice->id, 'amount' => 100000]]];

    $this->actingAs($collector)->post(route('billing.invoices.pay-cash', $invoice), $payload)
        ->assertSessionHasNoErrors();

    $this->actingAs($collector)->post(route('billing.invoices.pay-cash', $invoice), $payload)
        ->assertSessionHasErrors('items');

    expect($invoice->payments()->count())->toBe(1);
});

test('a cash payment larger than the remaining balance is rejected', function () {
    $sales = Sales::factory()->create();
    $collector = User::factory()->create(['roles' => ['collector']]);
    $invoice = createInvoiceForSales($sales, collector: $collector);

    $this->actingAs($collector)
        ->post(route('billing.invoices.pay-cash', $invoice), [
            'items' => [['invoice_id' => $invoice->id, 'amount' => 250000]],
        ])
        ->assertSessionHasErrors('items');

    expect($invoice->payments()->count())->toBe(0)
        ->and($invoice->fresh()->status)->not->toBe('paid');
});

test('the kepala keeps their own rate minus each referral\'s, never below zero', function () {
    $kepala = Sales::factory()->create();
    $small = Sales::factory()->referralOf($kepala)->create();
    $big = Sales::factory()->referralOf($kepala)->create();
    $generous = Sales::factory()->referralOf($kepala)->create();

    SalesCommissionRule::create(['sales_id' => $kepala->id, 'type' => 'self', 'first_join_amount' => 0, 'monthly_amount' => 10000]);
    SalesCommissionRule::create(['sales_id' => $small->id, 'type' => 'self', 'first_join_amount' => 0, 'monthly_amount' => 7000]);
    SalesCommissionRule::create(['sales_id' => $big->id, 'type' => 'self', 'first_join_amount' => 0, 'monthly_amount' => 3000]);
    // The kepala gave this one their whole rate.
    SalesCommissionRule::create(['sales_id' => $generous->id, 'type' => 'self', 'first_join_amount' => 0, 'monthly_amount' => 10000]);
    // Old "Untuk Kepala" rows are no longer used.
    SalesCommissionRule::create(['sales_id' => $small->id, 'type' => 'referral', 'first_join_amount' => 0, 'monthly_amount' => 99000]);

    $collector = User::factory()->create(['roles' => ['collector']]);

    foreach ([$small, $big, $generous] as $referral) {
        $invoice = createInvoiceForSales($referral, collector: $collector);
        $this->actingAs($collector)->post(route('billing.invoices.pay-cash', $invoice), [
            'items' => [['invoice_id' => $invoice->id, 'amount' => 100000]],
        ]);
    }

    expect(Commission::where('sales_id', $kepala->id)->orderBy('amount')->pluck('amount')->all())->toBe([3000.0, 7000.0]);
});
