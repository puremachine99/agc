<?php

use App\Models\Client;
use App\Models\Commission;
use App\Models\CommissionPayout;
use App\Models\Invoice;
use App\Models\Package;
use App\Models\Payment;
use App\Models\Sales;
use App\Models\SalesCommissionRule;
use App\Models\User;
use App\Notifications\CommissionPayoutPaid;
use App\Services\CommissionService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->travelTo(Carbon::create(2026, 11, 20, 10));
    $this->withSession(['auth.password_confirmed_at' => time()]);
});

/**
 * A pending commission for this sales, earned at the given date.
 */
function payrollCommission(Sales $sales, float $amount, string $earnedAt, string $status = 'pending'): Commission
{
    $package = Package::firstOrCreate(['name' => 'Paket Payroll'], ['price' => 100000, 'is_active' => true]);

    $client = Client::create([
        'sales_id' => $sales->id,
        'package_id' => $package->id,
        'name' => 'Client '.fake()->unique()->numberBetween(1, 99999),
        'status' => 'active',
        'billing_due_day' => 10,
        'joined_at' => $earnedAt,
    ]);

    $commission = Commission::create([
        'sales_id' => $sales->id,
        'client_id' => $client->id,
        'type' => 'monthly',
        'amount' => $amount,
        'status' => $status,
        'paid_at' => $status === 'paid' ? $earnedAt : null,
    ]);

    $commission->forceFill(['created_at' => $earnedAt, 'updated_at' => $earnedAt])->save();

    return $commission;
}

function bankedSales(array $overrides = []): Sales
{
    return Sales::factory()->create([
        'bank_name' => 'BRI',
        'bank_account_number' => '0123456789',
        'bank_account_name' => 'Budi Santoso',
        ...$overrides,
    ]);
}

test('the payroll page shows what each sales is owed, including last month leftovers', function () {
    $budi = bankedSales(['name' => 'Budi']);
    $sari = bankedSales(['name' => 'Sari']);

    payrollCommission($budi, 50000, '2026-11-05');
    payrollCommission($budi, 10000, '2026-10-12');
    payrollCommission($sari, 25000, '2026-11-07', 'paid');
    payrollCommission($sari, 5000, '2026-12-02');

    $this->actingAs(User::factory()->create())
        ->get(route('sales.payroll', ['year' => 2026, 'month' => 11]))
        ->assertInertia(fn (Assert $page) => $page
            ->component('sales/Payroll')
            ->where('periodLabel', 'November 2026')
            ->has('rows', 2)
            ->where('rows.0.name', 'Budi')
            ->where('rows.0.earned_in_period', 50000)
            ->where('rows.0.outstanding', 60000)
            ->where('rows.0.arrears', 10000)
            ->where('rows.0.payroll_status', 'unpaid')
            ->where('rows.1.name', 'Sari')
            ->where('rows.1.outstanding', 0)
            ->where('rows.1.payroll_status', 'paid'));
});

test('paying a sales settles every pending commission up to the end of the period as one payout', function () {
    Notification::fake();

    $salesUser = User::factory()->create(['roles' => ['sales']]);
    $sales = bankedSales(['user_id' => $salesUser->id]);

    $october = payrollCommission($sales, 10000, '2026-10-12');
    $november = payrollCommission($sales, 50000, '2026-11-05');
    $december = payrollCommission($sales, 5000, '2026-12-02');

    $admin = User::factory()->create();

    $this->actingAs($admin)
        ->post(route('sales.payroll.pay'), [
            'year' => 2026,
            'month' => 11,
            'sales_ids' => [$sales->id],
            'reference' => 'BATCH-NOV',
        ])
        ->assertRedirect(route('sales.payroll', ['year' => 2026, 'month' => 11]));

    $payout = CommissionPayout::sole();

    expect($payout->amount)->toBe(60000.0)
        ->and($payout->commissions_count)->toBe(2)
        ->and($payout->period_month)->toBe(11)
        ->and($payout->bank_account_number)->toBe('0123456789')
        ->and($payout->reference)->toBe('BATCH-NOV')
        ->and($payout->paid_by)->toBe($admin->id)
        ->and($october->fresh()->status)->toBe('paid')
        ->and($november->fresh()->commission_payout_id)->toBe($payout->id)
        ->and($december->fresh()->status)->toBe('pending');

    Notification::assertSentTo($salesUser, CommissionPayoutPaid::class);

    // Paying again finds nothing left and creates no second payout.
    $this->actingAs($admin)->post(route('sales.payroll.pay'), [
        'year' => 2026,
        'month' => 11,
        'sales_ids' => [$sales->id],
    ]);

    expect(CommissionPayout::count())->toBe(1);

    $this->actingAs($admin)
        ->get(route('sales.payroll', ['year' => 2026, 'month' => 11]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('rows.0.payroll_status', 'paid')
            ->where('rows.0.paid_in_period', 60000)
            ->has('payouts', 1));
});

test('a commission earned after a partial payout makes the period partially paid', function () {
    $sales = bankedSales();
    payrollCommission($sales, 50000, '2026-11-05');

    $admin = User::factory()->create();
    $this->actingAs($admin)->post(route('sales.payroll.pay'), ['year' => 2026, 'month' => 11, 'sales_ids' => [$sales->id]]);

    payrollCommission($sales, 5000, '2026-11-18');

    $this->actingAs($admin)
        ->get(route('sales.payroll', ['year' => 2026, 'month' => 11]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('rows.0.outstanding', 5000)
            ->where('rows.0.paid_in_period', 50000)
            ->where('rows.0.payroll_status', 'partial'));
});

test('a future month cannot be paid', function () {
    $sales = bankedSales();
    payrollCommission($sales, 50000, '2026-11-05');

    $this->actingAs(User::factory()->create())
        ->post(route('sales.payroll.pay'), ['year' => 2026, 'month' => 12, 'sales_ids' => [$sales->id]])
        ->assertSessionHasErrors('month');

    expect(CommissionPayout::count())->toBe(0);
});

test('marking payroll as transferred requires a recently confirmed password', function () {
    $sales = bankedSales();
    payrollCommission($sales, 50000, '2026-11-05');

    $this->withSession(['auth.password_confirmed_at' => null])
        ->actingAs(User::factory()->create())
        ->post(route('sales.payroll.pay'), ['year' => 2026, 'month' => 11, 'sales_ids' => [$sales->id]])
        ->assertRedirect(route('password.confirm'));

    expect(CommissionPayout::count())->toBe(0);
});

test('the bank file lists only sales still owed money who have a bank account', function () {
    $budi = bankedSales(['name' => 'Budi', 'bank_account_name' => 'Budi Santoso']);
    $noBank = Sales::factory()->create(['name' => 'Tanpa Rekening']);
    $paid = bankedSales(['name' => 'Sudah Lunas']);

    payrollCommission($budi, 50000, '2026-11-05');
    payrollCommission($budi, 10000, '2026-10-12');
    payrollCommission($noBank, 20000, '2026-11-05');
    payrollCommission($paid, 30000, '2026-11-05', 'paid');

    $response = $this->actingAs(User::factory()->create())
        ->get(route('sales.payroll.export', ['year' => 2026, 'month' => 11]));

    $response->assertOk()
        ->assertDownload('payroll-komisi-2026-11.csv');

    $lines = array_map('str_getcsv', array_filter(explode("\n", $response->streamedContent())));

    expect($lines)->toHaveCount(2)
        ->and($lines[0])->toBe(['No', 'Nama Penerima', 'Bank', 'No Rekening', 'Nominal', 'Keterangan'])
        ->and($lines[1])->toBe(['1', 'Budi Santoso', 'BRI', '0123456789', '60000', 'Komisi November 2026 - Budi']);
});

test('users without the payroll permissions cannot open, export or pay', function () {
    $sales = bankedSales();
    $user = User::factory()->create(['roles' => ['collector']]);

    $this->actingAs($user)->get(route('sales.payroll'))->assertForbidden();
    $this->actingAs($user)->get(route('sales.payroll.export'))->assertForbidden();
    $this->actingAs($user)
        ->post(route('sales.payroll.pay'), ['year' => 2026, 'month' => 11, 'sales_ids' => [$sales->id]])
        ->assertForbidden();
});

/**
 * A client of this sales whose given months were backfilled through
 * "Input Riwayat", each paid on the 5th at the given bill amount.
 *
 * @param  array<string, int>  $months  "YYYY-MM" => bill amount
 */
function importedClient(Sales $sales, string $name, array $months): Client
{
    $client = Client::create([
        'sales_id' => $sales->id,
        'package_id' => Package::firstOrCreate(['name' => 'Paket Payroll'], ['price' => 100000, 'is_active' => true])->id,
        'name' => $name,
        'status' => 'active',
        'billing_due_day' => 10,
        'joined_at' => '2026-01-01',
    ]);

    foreach ($months as $period => $amount) {
        $paidAt = Carbon::parse("{$period}-05");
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

    app(CommissionService::class)->creditHistory($client);

    return $client;
}

test('imported-history commissions are tracked per sales and client, hiding Rp0 clients', function () {
    $budi = bankedSales(['name' => 'Budi']);
    SalesCommissionRule::factory()->create([
        'sales_id' => $budi->id, 'type' => 'self',
        'first_join_amount' => 0, 'monthly_amount' => 10000, 'monthly_from_second_payment' => false,
    ]);

    importedClient($budi, 'Ani', ['2026-08' => 100000, '2026-09' => 100000, '2026-10' => 100000]);
    importedClient($budi, 'Gratis', ['2026-09' => 0]);
    payrollCommission($budi, 50000, '2026-11-05');

    $this->actingAs(User::factory()->create())
        ->get(route('sales.payroll', ['year' => 2026, 'month' => 11]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('rows.0.outstanding', 80000)
            ->where('rows.0.history_outstanding', 30000)
            ->has('history', 1)
            ->where('history.0.name', 'Budi')
            ->where('history.0.clients_count', 1)
            ->where('history.0.invoices_count', 3)
            ->where('history.0.first_period', '2026-08')
            ->where('history.0.last_period', '2026-10')
            ->where('history.0.total', 30000)
            ->where('history.0.pending', 30000)
            ->where('history.0.status', 'unpaid')
            ->has('history.0.clients', 1)
            ->where('history.0.clients.0.name', 'Ani')
            ->where('history.0.clients.0.invoice_total', 300000));
});

test('imported-history commissions can be marked as paid outside the app, leaving new ones owed', function () {
    Notification::fake();

    $salesUser = User::factory()->create(['roles' => ['sales']]);
    $sales = bankedSales(['user_id' => $salesUser->id]);
    SalesCommissionRule::factory()->create([
        'sales_id' => $sales->id, 'type' => 'self',
        'first_join_amount' => 0, 'monthly_amount' => 10000, 'monthly_from_second_payment' => false,
    ]);

    importedClient($sales, 'Ani', ['2026-09' => 100000, '2026-10' => 100000]);
    $live = payrollCommission($sales, 50000, '2026-11-05');

    $admin = User::factory()->create();

    $this->actingAs($admin)
        ->post(route('sales.payroll.settle-history'), [
            'year' => 2026,
            'month' => 11,
            'sales_ids' => [$sales->id],
            'reference' => 'Sudah dibayar dari spreadsheet',
        ])
        ->assertRedirect(route('sales.payroll', ['year' => 2026, 'month' => 11]));

    $payout = CommissionPayout::sole();

    expect($payout->method)->toBe(CommissionPayout::METHOD_EXTERNAL)
        ->and($payout->amount)->toBe(20000.0)
        ->and($payout->commissions_count)->toBe(2)
        ->and($payout->bank_account_number)->toBeNull()
        ->and($payout->reference)->toBe('Sudah dibayar dari spreadsheet')
        ->and(Commission::where('is_history', true)->pluck('status')->unique()->all())->toBe(['paid'])
        ->and($live->fresh()->status)->toBe('pending');

    Notification::assertNothingSent();

    $this->actingAs($admin)
        ->get(route('sales.payroll', ['year' => 2026, 'month' => 11]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('rows.0.outstanding', 50000)
            ->where('rows.0.history_outstanding', 0)
            ->where('history.0.status', 'paid')
            ->where('history.0.settled_external', 20000)
            ->where('payouts.0.method', 'external'));
});

test('marking history as paid outside the app requires the pay permission and a confirmed password', function () {
    $sales = bankedSales();

    $this->actingAs(User::factory()->create(['roles' => ['collector']]))
        ->post(route('sales.payroll.settle-history'), ['year' => 2026, 'month' => 11, 'sales_ids' => [$sales->id]])
        ->assertForbidden();

    $this->withSession(['auth.password_confirmed_at' => null])
        ->actingAs(User::factory()->create())
        ->post(route('sales.payroll.settle-history'), ['year' => 2026, 'month' => 11, 'sales_ids' => [$sales->id]])
        ->assertRedirect(route('password.confirm'));
});

test('the payroll bank account can be set on a sales, keeping only the digits of the account number', function () {
    $sales = Sales::factory()->create();

    $this->actingAs(User::factory()->create())
        ->put(route('sales.update', $sales), [
            'name' => $sales->name,
            'status' => 'active',
            'bank_name' => 'BCA',
            'bank_account_number' => '123-456 7890',
            'bank_account_name' => 'Sari Dewi',
        ])
        ->assertRedirect(route('sales.index'))
        ->assertSessionHasNoErrors();

    $sales->refresh();

    expect($sales->bank_account_number)->toBe('1234567890')
        ->and($sales->hasBankAccount())->toBeTrue();
});
