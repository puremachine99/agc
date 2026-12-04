<?php

use App\Models\Client;
use App\Models\Commission;
use App\Models\Invoice;
use App\Models\Package;
use App\Models\Payment;
use App\Models\Sales;
use App\Models\SalesCommissionRule;
use App\Models\User;
use App\Services\BillingService;
use App\Services\CommissionService;
use Illuminate\Support\Carbon;

function historyClient(string $name = 'Client Riwayat'): Client
{
    $package = Package::create(['name' => 'Paket Riwayat', 'price' => 150000, 'is_active' => true]);

    return Client::create([
        'sales_id' => Sales::factory()->create()->id,
        'package_id' => $package->id,
        'name' => $name,
        'status' => 'active',
        'billing_due_day' => 10,
        'joined_at' => now(),
    ]);
}

test('admin backfills several months, each row settling its own month', function () {
    $client = historyClient();

    $this->actingAs(User::factory()->create())
        ->post(route('billing.clients.payment-history.store', $client), [
            'rows' => [['paid_at' => '2025-03-05'], ['paid_at' => '2025-02-05'], ['paid_at' => '2025-01-07']],
            'method' => 'transfer',
            'reference' => 'import lama',
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $invoices = Invoice::where('client_id', $client->id)->orderBy('period_month')->get();
    expect($invoices)->toHaveCount(3)
        ->and($invoices->pluck('period_month')->all())->toBe([1, 2, 3])
        ->and($invoices->pluck('status')->unique()->all())->toBe(['paid']);

    $payment = $invoices->first()->payments()->first();
    expect($payment->method)->toBe('transfer')
        ->and($payment->amount)->toBe(150000.0)
        ->and($payment->collector_id)->toBeNull()
        ->and($payment->paid_at->toDateString())->toBe('2025-01-07');
    // The sales has no commission rule, so nothing is earned.
    expect(Commission::count())->toBe(0);
});

test('backfilled months credit history commissions dated on each payment, first payment by date', function () {
    $client = historyClient();
    SalesCommissionRule::factory()->create([
        'sales_id' => $client->sales_id,
        'type' => 'self',
        'first_join_amount' => 50000,
        'monthly_amount' => 10000,
        'monthly_from_second_payment' => true,
    ]);

    $this->actingAs(User::factory()->create())
        ->post(route('billing.clients.payment-history.store', $client), [
            'rows' => [['paid_at' => '2025-03-05'], ['paid_at' => '2025-02-05'], ['paid_at' => '2025-01-07']],
            'method' => 'transfer',
        ])
        ->assertSessionHasNoErrors();

    $commissions = Commission::orderBy('created_at')->orderBy('type')->get();

    // January is the first payment (by date, though entered last): first
    // join only. February and March earn the monthly commission.
    expect($commissions)->toHaveCount(3)
        ->and($commissions->every->is_history)->toBeTrue()
        ->and($commissions->pluck('status')->unique()->all())->toBe(['pending'])
        ->and($commissions->map(fn ($c) => [$c->type, $c->amount, $c->created_at->toDateString()])->all())->toBe([
            ['first_join', 50000.0, '2025-01-07'],
            ['monthly', 10000.0, '2025-02-05'],
            ['monthly', 10000.0, '2025-03-05'],
        ]);

    // A later batch of older months does not credit a second first join.
    $this->actingAs(User::factory()->create())
        ->post(route('billing.clients.payment-history.store', $client), [
            'rows' => [['paid_at' => '2024-12-05']],
            'method' => 'transfer',
        ]);

    expect(Commission::where('type', 'first_join')->count())->toBe(1)
        ->and(Commission::count())->toBe(4);
});

test('a live invoice created before the history backfill is a regular monthly payment, not a second first join', function () {
    $client = historyClient();
    SalesCommissionRule::factory()->create([
        'sales_id' => $client->sales_id,
        'type' => 'self',
        'first_join_amount' => 100000,
        'monthly_amount' => 10000,
        'monthly_from_second_payment' => true,
    ]);

    // The live bill exists first (lowest id), the older months are input later.
    $liveInvoice = Invoice::create([
        'client_id' => $client->id,
        'period_month' => 4,
        'period_year' => 2025,
        'amount' => 150000,
        'status' => 'unpaid',
        'due_date' => now(),
    ]);

    $admin = User::factory()->create();

    $this->actingAs($admin)
        ->post(route('billing.clients.payment-history.store', $client), [
            'rows' => [['paid_at' => '2025-01-10'], ['paid_at' => '2025-02-10'], ['paid_at' => '2025-03-10']],
            'method' => 'cash',
        ])
        ->assertSessionHasNoErrors();

    expect(app(CommissionService::class)->isFirstInvoice($liveInvoice->fresh()))->toBeFalse();

    $this->actingAs($admin)
        ->post(route('billing.invoices.pay-cash', $liveInvoice), [
            'items' => [['invoice_id' => $liveInvoice->id, 'amount' => 150000]],
        ])
        ->assertSessionHasNoErrors();

    expect(Commission::where('type', 'first_join')->count())->toBe(1)
        ->and(Commission::where('type', 'first_join')->value('is_history'))->toBeTrue()
        ->and(Commission::where('invoice_id', $liveInvoice->id)->sole())
        ->type->toBe('monthly')
        ->amount->toBe(10000.0)
        ->is_history->toBeFalse();
});

test('the backfill command credits old history payments once and skips Rp0 bills', function () {
    $client = historyClient();
    SalesCommissionRule::factory()->create([
        'sales_id' => $client->sales_id,
        'type' => 'self',
        'first_join_amount' => 0,
        'monthly_amount' => 10000,
        'monthly_from_second_payment' => false,
    ]);

    foreach (['2025-01-05' => 150000, '2025-02-05' => 150000, '2025-03-05' => 0] as $date => $amount) {
        $paidAt = Carbon::parse($date);
        $invoice = Invoice::create([
            'client_id' => $client->id,
            'period_month' => $paidAt->month,
            'period_year' => $paidAt->year,
            'amount' => $amount,
            'status' => 'paid',
            'paid_at' => $paidAt,
            'due_date' => $paidAt,
        ]);
        Payment::create(['invoice_id' => $invoice->id, 'method' => 'cash', 'amount' => $amount, 'is_history' => true, 'paid_at' => $paidAt]);
    }

    $this->artisan('commissions:credit-history')->assertSuccessful();
    $this->artisan('commissions:credit-history')->assertSuccessful();

    expect(Commission::count())->toBe(2)
        ->and(Commission::pluck('amount')->all())->toBe([10000.0, 10000.0])
        ->and(Commission::where('is_history', false)->count())->toBe(0);
});

test('removing a backfilled payment drops its unpaid history commissions and re-credits the rest', function () {
    $client = historyClient();
    SalesCommissionRule::factory()->create([
        'sales_id' => $client->sales_id,
        'type' => 'self',
        'first_join_amount' => 50000,
        'monthly_amount' => 10000,
        'monthly_from_second_payment' => true,
    ]);

    $this->actingAs(User::factory()->create())
        ->withSession(['auth.password_confirmed_at' => time()])
        ->post(route('billing.clients.payment-history.store', $client), [
            'rows' => [['paid_at' => '2025-01-07'], ['paid_at' => '2025-02-05']],
            'method' => 'cash',
        ]);

    $january = Payment::orderBy('paid_at')->first();

    $this->delete(route('billing.payments.destroy', $january))->assertSessionHasNoErrors();

    // February is now the first payment: first join, no monthly.
    $commissions = Commission::all();
    expect($commissions)->toHaveCount(1)
        ->and($commissions->first()->type)->toBe('first_join')
        ->and($commissions->first()->created_at->toDateString())->toBe('2025-02-05');
});

test('already paid or duplicated months are rejected and nothing is saved', function (array $secondRows) {
    $client = historyClient();
    $actor = User::factory()->create();
    $url = route('billing.clients.payment-history.store', $client);

    $this->actingAs($actor)->post($url, ['rows' => [['paid_at' => '2025-01-10']], 'method' => 'cash']);

    $this->actingAs($actor)
        ->post($url, ['rows' => $secondRows, 'method' => 'cash'])
        ->assertSessionHasErrors('rows');

    expect(Invoice::where('client_id', $client->id)->count())->toBe(1);
})->with([
    'already paid' => [[['paid_at' => '2025-02-10'], ['paid_at' => '2025-01-20']]],
    'duplicate month' => [[['paid_at' => '2025-04-01'], ['paid_at' => '2025-04-15']]],
]);

test('future paid date is rejected', function () {
    $this->actingAs(User::factory()->create())
        ->post(route('billing.clients.payment-history.store', historyClient()), [
            'rows' => [['paid_at' => now()->addDay()->toDateString()]],
            'method' => 'cash',
        ])
        ->assertSessionHasErrors('rows.0.paid_at');
});

test('payments page marks clients whose history was already input', function () {
    $done = historyClient('A Sudah');
    historyClient('B Belum');

    $this->actingAs(User::factory()->create())
        ->post(route('billing.clients.payment-history.store', $done), [
            'rows' => [['paid_at' => '2025-05-01'], ['paid_at' => '2025-04-01']],
            'method' => 'cash',
        ]);

    $this->actingAs(User::factory()->create())
        ->get(route('billing.payments'))
        ->assertInertia(fn ($page) => $page
            ->has('clients', 2)
            ->where('clients.0.name', 'A Sudah')
            ->where('clients.0.history_since', 202504)
            ->where('clients.1.history_since', null));
});

test('the history client picker lists each clients sales so same-named clients can be told apart', function () {
    $first = historyClient('Siswanto');
    $second = historyClient('Siswanto');

    $this->actingAs(User::factory()->create())
        ->get(route('billing.payments'))
        ->assertInertia(fn ($page) => $page
            ->has('clients', 2)
            ->where('clients.0.sales.id', $first->sales_id)
            ->where('clients.0.sales.name', $first->sales->name)
            ->where('clients.1.sales.id', $second->sales_id));
});

test('months paid in advance get their invoices issued now and settled on the payment date', function () {
    $this->travelTo(Carbon::create(2026, 11, 28, 10));

    $client = historyClient('Bayar Setahun');
    SalesCommissionRule::factory()->create([
        'sales_id' => $client->sales_id, 'type' => 'self',
        'first_join_amount' => 0, 'monthly_amount' => 10000, 'monthly_from_second_payment' => false,
    ]);

    $rows = [['paid_at' => '2026-11-28']];

    foreach (range(1, 12) as $ahead) {
        $rows[] = ['paid_at' => '2026-11-28', 'period' => Carbon::create(2026, 11, 1)->addMonthsNoOverflow($ahead)->format('Y-m')];
    }

    $this->actingAs(User::factory()->create())
        ->post(route('billing.clients.payment-history.store', $client), ['rows' => $rows, 'method' => 'cash'])
        ->assertSessionHasNoErrors();

    $invoices = Invoice::where('client_id', $client->id)->orderBy('period_year')->orderBy('period_month')->get();

    expect($invoices)->toHaveCount(13)
        ->and($invoices->first()->period_month)->toBe(11)
        ->and($invoices->last()->period_month)->toBe(11)
        ->and($invoices->last()->period_year)->toBe(2027)
        ->and($invoices->pluck('status')->unique()->all())->toBe(['paid'])
        ->and($invoices->map(fn ($invoice) => $invoice->paid_at->toDateString())->unique()->all())->toBe(['2026-11-28'])
        ->and(Payment::count())->toBe(13)
        // Each month earns its commission, all dated on the day the money came in.
        ->and(Commission::count())->toBe(13)
        ->and(Commission::pluck('created_at')->map->toDateString()->unique()->all())->toBe(['2026-11-28']);

    // The monthly run later finds the prepaid month and leaves it paid.
    $this->travelTo(Carbon::create(2027, 3, 1, 1));
    app(BillingService::class)->generateMonthlyInvoices(3, 2027);

    expect(Invoice::where('client_id', $client->id)->where('period_year', 2027)->where('period_month', 3)->sole()->status)->toBe('paid');
});

test('advance payments are limited in how far ahead they go and must not repeat a month', function (array $rows) {
    $this->travelTo(Carbon::create(2026, 11, 28, 10));

    $this->actingAs(User::factory()->create())
        ->post(route('billing.clients.payment-history.store', historyClient()), ['rows' => $rows, 'method' => 'cash'])
        ->assertSessionHasErrors();

    expect(Invoice::count())->toBe(0);
})->with([
    'more than 24 months ahead' => [[['paid_at' => '2026-11-28', 'period' => '2028-12']]],
    'bad period format' => [[['paid_at' => '2026-11-28', 'period' => '12-2026']]],
    'same month twice' => [[['paid_at' => '2026-11-28'], ['paid_at' => '2026-11-28', 'period' => '2026-11']]],
]);

test('a first payment under a rule paying monthly from the start earns first join and monthly on the same date', function () {
    $client = historyClient();
    SalesCommissionRule::factory()->create([
        'sales_id' => $client->sales_id,
        'type' => 'self',
        'first_join_amount' => 50000,
        'monthly_amount' => 8000,
        'monthly_from_second_payment' => false,
    ]);

    $paidAt = Carbon::parse('2026-09-27');
    $invoice = Invoice::create([
        'client_id' => $client->id, 'period_month' => 9, 'period_year' => 2026, 'amount' => 150000,
        'status' => 'paid', 'paid_at' => $paidAt, 'due_date' => $paidAt,
    ]);
    Payment::create(['invoice_id' => $invoice->id, 'method' => 'cash', 'amount' => 150000, 'is_history' => true, 'paid_at' => $paidAt]);

    $this->artisan('commissions:credit-history')->assertSuccessful();

    $commissions = Commission::orderBy('type')->get();

    // The commission list pairs these two into one "first payment" line by
    // client, earner and date, so they must share the payment's date.
    expect($commissions->pluck('type')->all())->toBe(['first_join', 'monthly'])
        ->and($commissions->sum('amount'))->toBe(58000.0)
        ->and($commissions->pluck('created_at')->map->toDateString()->unique()->all())->toBe(['2026-09-27']);
});

test('a client on a free package gets no Rp0 bill from backfilled history', function () {
    $client = historyClient('Masjid');
    $client->update(['package_id' => Package::create(['name' => 'GRATIS', 'price' => 0, 'is_active' => true])->id]);

    $this->actingAs(User::factory()->create())
        ->post(route('billing.clients.payment-history.store', $client), [
            'rows' => [['paid_at' => '2025-01-07']],
            'method' => 'cash',
        ])
        ->assertSessionHasErrors();

    expect(Invoice::where('client_id', $client->id)->count())->toBe(0);
});
