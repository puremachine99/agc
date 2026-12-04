<?php

use App\Models\CashDeposit;
use App\Models\Client;
use App\Models\Commission;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\Package;
use App\Models\Payment;
use App\Models\Sales;
use App\Models\User;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(fn () => Carbon::setTestNow('2026-08-20'));

function createFinanceInvoice(string $status, int $amount = 100000, array $overrides = []): Invoice
{
    $package = Package::create(['name' => 'Paket Test', 'price' => $amount, 'is_active' => true]);

    $client = Client::create([
        'sales_id' => Sales::factory()->create()->id,
        'package_id' => $package->id,
        'name' => $overrides['client_name'] ?? 'Client Finance',
        'status' => 'active',
        'billing_due_day' => 15,
        'joined_at' => now(),
    ]);

    unset($overrides['client_name']);

    return Invoice::create(array_merge([
        'client_id' => $client->id,
        'period_month' => 8,
        'period_year' => 2026,
        'amount' => $amount,
        'status' => $status,
        'due_date' => '2026-08-15',
        'paid_at' => $status === 'paid' ? '2026-08-10' : null,
    ], $overrides));
}

function financeDashboardAdmin(): User
{
    return User::factory()->create(['roles' => ['admin']]);
}

test('the finance dashboard summarises income, expenses and net per month', function () {
    $paid = createFinanceInvoice('paid', 300000);
    createFinanceInvoice('unpaid', 150000);

    Payment::create(['invoice_id' => $paid->id, 'method' => 'cash', 'amount' => 200000, 'paid_at' => '2026-08-10']);
    Payment::create(['invoice_id' => $paid->id, 'method' => 'midtrans', 'amount' => 100000, 'paid_at' => '2026-07-03']);
    Payment::create(['invoice_id' => $paid->id, 'method' => 'cash', 'amount' => 999999, 'paid_at' => '2025-12-31']);

    Expense::factory()->create(['spent_at' => '2026-08-01', 'category' => 'bandwidth', 'amount' => 250000]);
    Expense::factory()->create(['spent_at' => '2025-12-01', 'category' => 'gaji', 'amount' => 888888]);

    $this->actingAs(financeDashboardAdmin())
        ->get(route('finance.dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('finance/Dashboard')
            ->where('selectedYear', 2026)
            ->where('selectedMonth', null)
            ->where('availableYears', [2026, 2025])
            ->has('monthly', 12)
            ->where('monthly.6.received', 100000)
            ->where('monthly.7.received', 200000)
            ->where('monthly.7.operational', 250000)
            ->where('monthly.7.net', -50000)
            ->where('monthly.7.billed', 450000)
            ->where('totals.received', 300000)
            ->where('totals.operational', 250000)
            ->where('totals.cost', 250000)
            ->where('totals.net', 50000)
            ->where('previousTotals.received', 999999)
            ->where('previousTotals.operational', 888888)
            ->where('incomeByMethod.0.key', 'cash')
            ->where('incomeByMethod.0.value', 200000)
            ->where('incomeByMethod.2.value', 100000)
            ->has('costBreakdown', 1),
        );
});

test('billed revenue, what was collected of it and the collection rate come from invoices of the period', function () {
    // Rp450.000 billed for August; Rp300.000 of it paid, partly in September.
    $paid = createFinanceInvoice('paid', 300000);
    createFinanceInvoice('unpaid', 150000);
    Payment::create(['invoice_id' => $paid->id, 'method' => 'cash', 'amount' => 100000, 'paid_at' => '2026-08-10']);
    Payment::create(['invoice_id' => $paid->id, 'method' => 'transfer', 'amount' => 200000, 'paid_at' => '2026-09-02']);

    // A July bill does not count as August omset.
    createFinanceInvoice('unpaid', 70000, ['period_month' => 7, 'due_date' => '2026-07-15']);

    $this->actingAs(financeDashboardAdmin())
        ->get(route('finance.dashboard', ['year' => 2026, 'month' => 8]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('selectedMonth', 8)
            ->where('period.label', 'Agustus 2026')
            ->where('period.previous_label', 'Juli 2026')
            ->where('totals.billed', 450000)
            ->where('totals.billed_count', 2)
            ->where('totals.collected', 300000)
            ->where('totals.collection_rate', 66.7)
            // Only the money that came in during August.
            ->where('totals.received', 100000)
            ->where('previousTotals.billed', 70000),
        );
});

test('commissions earned in the period count as a cost next to operasional', function () {
    $invoice = createFinanceInvoice('paid', 100000);
    Payment::create(['invoice_id' => $invoice->id, 'method' => 'cash', 'amount' => 100000, 'paid_at' => '2026-08-10']);
    Expense::factory()->create(['spent_at' => '2026-08-03', 'category' => 'listrik', 'amount' => 20000]);

    $commission = fn (string $type, int $amount, string $date, string $status = 'pending') => (new Commission)->forceFill([
        'sales_id' => $invoice->client->sales_id,
        'client_id' => $invoice->client_id,
        'type' => $type,
        'amount' => $amount,
        'status' => $status,
        'created_at' => $date,
        'updated_at' => $date,
    ])->save();

    $commission('first_join', 50000, '2026-08-10');
    $commission('monthly', 10000, '2026-08-10', 'paid');
    $commission('monthly', 99999, '2026-07-10');

    // Rp100.000 in − Rp20.000 listrik − Rp60.000 komisi = Rp20.000.
    $this->actingAs(financeDashboardAdmin())
        ->get(route('finance.dashboard', ['year' => 2026, 'month' => 8]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('totals.received', 100000)
            ->where('totals.operational', 20000)
            ->where('totals.commission', 60000)
            ->where('totals.cost', 80000)
            ->where('totals.net', 20000)
            ->where('totals.margin', 20)
            ->where('costBreakdown.0.key', 'commission_first_join')
            ->where('costBreakdown.0.value', 50000)
            ->has('costBreakdown', 3)
            // Still unpaid to the sales, whatever period is shown.
            ->where('position.commission_payable', 149999)
            ->where('position.commission_payable_count', 2),
        );
});

test('receivables are the unpaid balance after partial payments, aged by due date', function () {
    // Rp150.000 bill, Rp50.000 paid in cash: Rp100.000 still owed, 5 days late.
    $partial = createFinanceInvoice('unpaid', 150000, ['due_date' => '2026-08-15', 'client_name' => 'Sebagian']);
    Payment::create(['invoice_id' => $partial->id, 'method' => 'cash', 'amount' => 50000, 'paid_at' => '2026-08-10']);

    createFinanceInvoice('unpaid', 80000, ['due_date' => '2026-08-25', 'period_month' => 9]);
    createFinanceInvoice('unpaid', 70000, ['due_date' => '2026-06-01', 'period_month' => 6, 'client_name' => 'Nunggak Lama']);
    createFinanceInvoice('paid', 999999);

    $this->actingAs(financeDashboardAdmin())
        ->get(route('finance.dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('position.receivable', 250000)
            ->where('position.receivable_count', 3)
            ->where('position.overdue', 170000)
            ->where('position.overdue_count', 2)
            ->where('aging.0.key', 'current')
            ->where('aging.0.value', 80000)
            ->where('aging.1.value', 100000)
            ->where('aging.2.value', 0)
            ->where('aging.3.value', 70000)
            ->has('topArrears', 2)
            ->where('topArrears.0.name', 'Sebagian')
            ->where('topArrears.0.amount', 100000)
            ->where('topArrears.1.name', 'Nunggak Lama')
            ->where('topArrears.1.oldest_due', '2026-06-01'),
        );
});

test('the position shows cash still held by collectors and the recurring revenue of active clients', function () {
    $collector = User::factory()->create(['roles' => ['collector']]);
    $invoice = createFinanceInvoice('paid', 100000);

    Payment::create(['invoice_id' => $invoice->id, 'collector_id' => $collector->id, 'method' => 'cash', 'amount' => 60000, 'paid_at' => '2026-08-10']);
    Payment::create(['invoice_id' => $invoice->id, 'collector_id' => $collector->id, 'method' => 'cash', 'amount' => 40000, 'paid_at' => '2026-08-11', 'deposited_at' => '2026-08-12']);

    $this->actingAs(financeDashboardAdmin())
        ->get(route('finance.dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('position.held_cash', 60000)
            ->where('position.held_count', 1)
            ->where('position.active_clients', 1)
            ->where('position.mrr', 100000)
            ->where('position.arpu', 100000)
            ->has('recentTransactions', 2)
            ->where('recentTransactions.0.direction', 'in')
            ->where('recentTransactions.0.amount', 40000),
        );
});

test('the dashboard shows per collector what was deposited in the period and what is still stuck', function () {
    $budi = User::factory()->create(['roles' => ['collector'], 'name' => 'Budi']);
    $sari = User::factory()->create(['roles' => ['collector'], 'name' => 'Sari']);
    $invoice = createFinanceInvoice('paid', 500000);
    $pendingDeposit = CashDeposit::factory()->create(['collector_id' => $budi->id, 'amount' => 30000]);

    // Budi: one payment not handed in, one in a setoran awaiting verification.
    Payment::create(['invoice_id' => $invoice->id, 'collector_id' => $budi->id, 'method' => 'cash', 'amount' => 50000, 'paid_at' => '2026-08-05']);
    Payment::create(['invoice_id' => $invoice->id, 'collector_id' => $budi->id, 'method' => 'transfer', 'amount' => 30000, 'paid_at' => '2026-08-06', 'cash_deposit_id' => $pendingDeposit->id]);
    // Sari: deposited this month, and deposited last month (outside the period).
    Payment::create(['invoice_id' => $invoice->id, 'collector_id' => $sari->id, 'method' => 'cash', 'amount' => 70000, 'paid_at' => '2026-08-02', 'deposited_at' => '2026-08-03']);
    Payment::create(['invoice_id' => $invoice->id, 'collector_id' => $sari->id, 'method' => 'cash', 'amount' => 20000, 'paid_at' => '2026-07-02', 'deposited_at' => '2026-07-03']);
    // Online payments never pass through a collector's hands.
    Payment::create(['invoice_id' => $invoice->id, 'collector_id' => $sari->id, 'method' => 'midtrans', 'amount' => 99000, 'paid_at' => '2026-08-04', 'deposited_at' => '2026-08-04']);

    $this->actingAs(financeDashboardAdmin())
        ->get(route('finance.dashboard', ['year' => 2026, 'month' => 8]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('collectorDeposits.deposited', 70000)
            ->where('collectorDeposits.deposited_count', 1)
            ->where('collectorDeposits.available', 50000)
            ->where('collectorDeposits.available_count', 1)
            ->where('collectorDeposits.pending', 30000)
            ->where('collectorDeposits.pending_count', 1)
            ->has('collectorDeposits.collectors', 2)
            ->where('collectorDeposits.collectors.0.name', 'Budi')
            ->where('collectorDeposits.collectors.0.available', 50000)
            ->where('collectorDeposits.collectors.0.pending', 30000)
            ->where('collectorDeposits.collectors.0.deposited', 0)
            ->whereNot('collectorDeposits.collectors.0.oldest_paid_at', null)
            ->where('collectorDeposits.collectors.1.name', 'Sari')
            ->where('collectorDeposits.collectors.1.available', 0)
            ->where('collectorDeposits.collectors.1.deposited', 70000),
        );
});

test('the finance dashboard can be filtered by year', function () {
    Expense::factory()->create(['spent_at' => '2025-12-01', 'category' => 'gaji', 'amount' => 888888]);

    $this->actingAs(financeDashboardAdmin())
        ->get(route('finance.dashboard', ['year' => 2025]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('selectedYear', 2025)
            ->where('totals.operational', 888888)
            ->where('monthly.11.operational', 888888)
            ->where('recentTransactions.0.direction', 'out'),
        );
});

test('non-admin roles cannot see the finance dashboard', function () {
    $this->actingAs(User::factory()->create(['roles' => ['sales']]))
        ->get(route('finance.dashboard'))
        ->assertForbidden();
});
