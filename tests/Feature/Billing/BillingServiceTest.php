<?php

use App\Models\Client;
use App\Models\Commission;
use App\Models\Invoice;
use App\Models\Package;
use App\Models\Sales;
use App\Models\SalesCommissionRule;
use App\Models\User;
use App\Services\BillingService;
use Illuminate\Validation\ValidationException;

function createBillingServiceTestClient(array $overrides = []): Client
{
    $package = Package::create([
        'name' => 'Paket Test',
        'price' => 100000,
        'is_active' => true,
    ]);

    $sales = Sales::factory()->create();

    return Client::create(array_merge([
        'sales_id' => $sales->id,
        'package_id' => $package->id,
        'name' => 'Client Test',
        'status' => 'active',
        'billing_due_day' => 15,
        'joined_at' => '2026-01-01',
    ], $overrides));
}

test('generating monthly invoices creates one invoice per active client using their package price and due day', function () {
    $client = createBillingServiceTestClient();

    $created = app(BillingService::class)->generateMonthlyInvoices(8, 2026);

    expect($created)->toBe(1);

    $invoice = Invoice::sole();

    expect($invoice->client_id)->toBe($client->id)
        ->and($invoice->amount)->toBe(100000.0)
        ->and($invoice->status)->toBe('unpaid')
        ->and($invoice->due_date->format('Y-m-d'))->toBe('2026-08-15');
});

test('generating monthly invoices is idempotent for the same period', function () {
    createBillingServiceTestClient();

    app(BillingService::class)->generateMonthlyInvoices(8, 2026);
    $secondRun = app(BillingService::class)->generateMonthlyInvoices(8, 2026);

    expect($secondRun)->toBe(0)
        ->and(Invoice::count())->toBe(1);
});

test('generating monthly invoices skips inactive clients', function () {
    createBillingServiceTestClient(['status' => 'inactive']);

    $created = app(BillingService::class)->generateMonthlyInvoices(8, 2026);

    expect($created)->toBe(0)
        ->and(Invoice::count())->toBe(0);
});

test('a reactivated client is not billed for the months it was inactive', function () {
    $this->travelTo('2026-12-10');

    $client = createBillingServiceTestClient(['status' => 'inactive', 'joined_at' => '2026-01-01']);
    $client->update(['status' => 'active']);

    expect($client->fresh()->billing_resumed_at->toDateString())->toBe('2026-12-10');

    $billing = app(BillingService::class);

    // A whole-year run would otherwise back-bill every missed month.
    expect($billing->generateInvoicesFor(2026))->toBe(0)
        ->and($billing->generateMonthlyInvoices(12, 2026))->toBe(0)
        ->and($billing->previewInvoicesFor(2026)['too_new_count'])->toBe(1);

    // Billing restarts the month after reactivation, like a new installation.
    $this->travelTo('2027-01-05');

    expect($billing->generateMonthlyInvoices(1, 2027))->toBe(1)
        ->and(Invoice::sole()->period_month)->toBe(1);
});

test('a client that was never inactive keeps being billed from its install month', function () {
    $this->travelTo('2026-12-10');

    $client = createBillingServiceTestClient(['joined_at' => '2026-01-01']);
    $client->update(['status' => 'suspended']);
    $client->update(['status' => 'active']);

    expect($client->fresh()->billing_resumed_at)->toBeNull()
        ->and(app(BillingService::class)->generateInvoicesFor(2026))->toBe(11);
});

test('paying several months in advance in one batch credits one monthly commission per settled invoice', function () {
    $sales = Sales::factory()->create();

    SalesCommissionRule::create([
        'sales_id' => $sales->id,
        'type' => 'self',
        'first_join_amount' => 0,
        'monthly_amount' => 15000,
    ]);

    $client = createBillingServiceTestClient(['sales_id' => $sales->id]);
    $collector = User::factory()->create();

    $now = now();
    $items = collect(range(0, 3))->map(fn (int $i) => [
        'period_month' => $now->copy()->addMonthsNoOverflow($i)->month,
        'period_year' => $now->copy()->addMonthsNoOverflow($i)->year,
        'amount' => 100000,
    ])->all();

    app(BillingService::class)->payCashBatch($client, $items, $collector);

    expect(Invoice::where('status', 'paid')->count())->toBe(4)
        ->and((float) Commission::where('type', 'monthly')->sum('amount'))->toBe(60000.0)
        ->and(Commission::where('type', 'monthly')->count())->toBe(4);
});

test('generating monthly invoices skips active clients without a package', function () {
    createBillingServiceTestClient(['package_id' => null]);

    expect(app(BillingService::class)->generateMonthlyInvoices(8, 2026))->toBe(0)
        ->and(Invoice::count())->toBe(0);
});

test('paying ahead is refused for a client without a package, but existing invoices can still be paid', function () {
    $client = createBillingServiceTestClient();
    app(BillingService::class)->generateMonthlyInvoices(8, 2026);
    $client->update(['package_id' => null]);
    $collector = User::factory()->create(['roles' => ['collector']]);

    $invoice = Invoice::sole();

    app(BillingService::class)->payCashBatch($client->fresh(), [['invoice_id' => $invoice->id, 'amount' => 100000]], $collector);

    expect($invoice->fresh()->status)->toBe('paid');

    expect(fn () => app(BillingService::class)->payCashBatch(
        $client->fresh(),
        [['period_month' => 9, 'period_year' => 2026, 'amount' => 100000]],
        $collector,
    ))->toThrow(ValidationException::class, 'belum punya paket');

    expect(Invoice::count())->toBe(1);
});
