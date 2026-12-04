<?php

use App\Models\Client;
use App\Models\CollectorList;
use App\Models\Invoice;
use App\Models\Package;
use App\Models\Payment;
use App\Models\Sales;
use App\Models\User;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Data used by every test (today is 15 Nov 2026):
 *
 *   Budi  (sales Sari, collector Yanti)
 *     Oct 100.000, due 10 Oct, unpaid, cash 40.000 paid 20 Oct (late, deposited)  → open 60.000, 36 days late
 *     Nov 100.000, due 10 Nov, paid,   cash 100.000 paid 9 Nov (on time, held)
 *   Ani   (no collector)
 *     Aug 150.000, due 10 Aug, unpaid                                               → 97 days late
 *     Nov 150.000, due 20 Nov, unpaid                                               → not due yet
 *   Citra Nov 100.000, due 14 Nov, unpaid                                           → 1 day late
 *   Dedi  Nov 100.000, due 15 Nov (today), unpaid                                   → not late yet
 *   Eka   Sep 100.000, due 10 Sep, paid, midtrans 100.000 paid 5 Sep (on time)
 */
beforeEach(function () {
    $this->travelTo(Carbon::create(2026, 11, 15, 10));
    $this->actingAs(User::factory()->create(['roles' => ['admin']]));

    $this->yanti = User::factory()->create(['roles' => ['collector'], 'name' => 'Yanti']);
    $this->sari = Sales::factory()->create(['name' => 'Sari']);
    $list = CollectorList::create(['name' => 'List Barat', 'collector_id' => $this->yanti->id]);

    $budi = monitorClient('Budi', $this->sari, $list);
    $ani = monitorClient('Ani');
    $citra = monitorClient('Citra');
    $dedi = monitorClient('Dedi');
    $eka = monitorClient('Eka');

    $this->budiOctober = monitorInvoice($budi, 10, 10, 100000);
    monitorPayment($this->budiOctober, 'cash', 40000, '2026-10-20', $this->yanti, deposited: true);
    $budiNovember = monitorInvoice($budi, 11, 10, 100000, 'paid');
    monitorPayment($budiNovember, 'cash', 100000, '2026-11-09', $this->yanti);

    monitorInvoice($ani, 8, 10, 150000);
    monitorInvoice($ani, 11, 20, 150000);
    monitorInvoice($citra, 11, 14, 100000);
    monitorInvoice($dedi, 11, 15, 100000);

    $ekaSeptember = monitorInvoice($eka, 9, 10, 100000, 'paid');
    monitorPayment($ekaSeptember, 'midtrans', 100000, '2026-09-05');
});

function monitorClient(string $name, ?Sales $sales = null, ?CollectorList $list = null): Client
{
    return Client::create([
        'sales_id' => ($sales ?? Sales::factory()->create())->id,
        'package_id' => Package::firstOrCreate(['name' => 'Paket Monitor'], ['price' => 100000, 'is_active' => true])->id,
        'collector_list_id' => $list?->id,
        'name' => $name,
        'status' => 'active',
        'billing_due_day' => 10,
        'joined_at' => '2026-01-01',
    ]);
}

function monitorInvoice(Client $client, int $month, int $dueDay, int $amount, string $status = 'unpaid'): Invoice
{
    return Invoice::create([
        'client_id' => $client->id,
        'period_month' => $month,
        'period_year' => 2026,
        'amount' => $amount,
        'status' => $status,
        'due_date' => Carbon::create(2026, $month, $dueDay),
        'paid_at' => $status === 'paid' ? Carbon::create(2026, $month, $dueDay - 1) : null,
    ]);
}

function monitorPayment(Invoice $invoice, string $method, int $amount, string $paidOn, ?User $collector = null, bool $deposited = false): Payment
{
    return Payment::create([
        'invoice_id' => $invoice->id,
        'collector_id' => $collector?->id,
        'method' => $method,
        'amount' => $amount,
        'paid_at' => Carbon::parse($paidOn.' 14:30:00'),
        'deposited_at' => $deposited ? Carbon::parse($paidOn.' 18:00:00') : null,
    ]);
}

test('the invoice summary counts partial payments as received and only the rest as outstanding', function () {
    $this->get(route('billing.invoices'))
        ->assertInertia(fn (Assert $page) => $page
            // 800.000 billed, 40.000 + 100.000 + 100.000 received.
            ->where('monitor.summary.count', 7)
            ->where('monitor.summary.billed', 800000)
            ->where('monitor.summary.paid', 240000)
            // 60.000 (Budi Oct) + 150.000 + 150.000 (Ani) + 100.000 (Citra) + 100.000 (Dedi).
            ->where('monitor.summary.outstanding', 560000)
            ->where('monitor.summary.collection_rate', 30)
            ->where('monitor.summary.paid_count', 2)
            // Budi Oct 60.000 + Ani Aug 150.000 + Citra 100.000; Dedi is due today.
            ->where('monitor.summary.overdue_count', 3)
            ->where('monitor.summary.overdue_amount', 310000));
});

test('invoice rows carry the amount already paid', function () {
    $this->get(route('billing.invoices', ['period' => '2026-10']))
        ->assertInertia(fn (Assert $page) => $page
            ->has('invoices.data', 1)
            ->where('invoices.data.0.id', $this->budiOctober->id)
            ->where('invoices.data.0.paid_amount', fn ($paid) => (float) $paid === 40000.0));
});

test('open balances are aged by days past the due date', function () {
    $this->get(route('billing.invoices'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('monitor.aging.0', ['key' => 'current', 'label' => 'Belum jatuh tempo', 'count' => 2, 'amount' => 250000])
            ->where('monitor.aging.1', ['key' => 'd30', 'label' => 'Telat 1–30 hari', 'count' => 1, 'amount' => 100000])
            ->where('monitor.aging.2', ['key' => 'd60', 'label' => 'Telat 31–60 hari', 'count' => 1, 'amount' => 60000])
            ->where('monitor.aging.3', ['key' => 'd90', 'label' => 'Telat 61–90 hari', 'count' => 0, 'amount' => 0])
            ->where('monitor.aging.4', ['key' => 'older', 'label' => 'Telat > 90 hari', 'count' => 1, 'amount' => 150000]));
});

test('the trend covers twelve periods split into received and open', function () {
    $this->get(route('billing.invoices'))
        ->assertInertia(fn (Assert $page) => $page
            ->has('monitor.trend', 12)
            ->where('monitor.trend.0.period', '2025-12')
            ->where('monitor.trend.11.period', '2026-11')
            ->where('monitor.trend.11.billed', 450000)
            ->where('monitor.trend.11.paid', 100000)
            ->where('monitor.trend.11.outstanding', 350000)
            ->where('monitor.trend.10.billed', 100000)
            ->where('monitor.trend.10.paid', 40000));

    // The period filter narrows the table and summary but only moves the trend's end.
    $this->get(route('billing.invoices', ['period' => '2026-10']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('monitor.summary.count', 1)
            ->has('monitor.trend', 12)
            ->where('monitor.trend.11.period', '2026-10')
            ->where('monitor.trend.10.period', '2026-09'));
});

test('top debtors, statuses and collector performance follow the filters', function () {
    $this->get(route('billing.invoices'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('monitor.topDebtors.0.name', 'Ani')
            ->where('monitor.topDebtors.0.months', 2)
            ->where('monitor.topDebtors.0.amount', 300000)
            ->where('monitor.topDebtors.0.oldest_due', '2026-08-10')
            ->has('monitor.topDebtors', 4)
            ->where('monitor.statuses.0', ['status' => 'paid', 'count' => 2, 'amount' => 200000])
            ->where('monitor.statuses.1', ['status' => 'unpaid', 'count' => 5, 'amount' => 600000])
            // Lowest collection rate first: the unassigned group, then Yanti.
            ->where('monitor.collectors.0.id', null)
            ->where('monitor.collectors.0.name', 'Belum ditugaskan')
            // 600.000 billed (Ani, Citra, Dedi, Eka), 100.000 received (Eka).
            ->where('monitor.collectors.0.rate', 16.7)
            ->where('monitor.collectors.1.name', 'Yanti')
            ->where('monitor.collectors.1.billed', 200000)
            ->where('monitor.collectors.1.paid', 140000)
            ->where('monitor.collectors.1.rate', 70));

    $this->get(route('billing.invoices', ['sales_id' => $this->sari->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('monitor.summary.count', 2)
            ->where('monitor.summary.paid', 140000)
            ->where('monitor.summary.outstanding', 60000)
            ->has('monitor.topDebtors', 1)
            ->has('monitor.collectors', 1));
});

test('invoices can be filtered by overdue or not yet due', function () {
    $total = fn (array $query) => $this->get(route('billing.invoices', $query))->viewData('page')['props']['invoices']['total'];

    expect($total(['due' => 'overdue']))->toBe(3)
        ->and($total(['due' => 'upcoming']))->toBe(2)
        ->and($total(['due' => 'bogus']))->toBe(7);
});

test('payment stats follow the filters and count held cash and late payments', function () {
    $this->get(route('billing.payments'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('stats.total', 240000)
            ->where('stats.count', 3)
            ->where('stats.average', 80000)
            ->where('stats.cash', 140000)
            ->where('stats.cash_count', 2)
            ->where('stats.midtrans', 100000)
            ->where('stats.transfer', 0)
            // Only the 9 Nov cash is still with the collector.
            ->where('stats.held_cash', 100000)
            ->where('stats.held_count', 1)
            // 20 Oct for an invoice due 10 Oct is late; the others are on time.
            ->where('stats.on_time_count', 2)
            ->where('stats.late_count', 1)
            ->where('monitor.collectors.0.name', 'Yanti')
            ->where('monitor.collectors.0.amount', 140000)
            ->where('monitor.collectors.0.count', 2));

    $total = fn (array $query) => $this->get(route('billing.payments', $query))->viewData('page')['props']['stats']['total'];

    expect($total(['date_from' => '2026-11-01', 'date_to' => '2026-11-30']))->toBe(100000.0)
        ->and($total(['date_from' => '2026-11-30', 'date_to' => '2026-10-01']))->toBe(140000.0)
        ->and($total(['date_from' => '2026-11-09', 'date_to' => '2026-11-09']))->toBe(100000.0)
        ->and($total(['collector' => (string) $this->yanti->id]))->toBe(140000.0)
        ->and($total(['collector' => 'none']))->toBe(100000.0)
        ->and($total(['deposit' => 'held']))->toBe(100000.0)
        ->and($total(['deposit' => 'deposited']))->toBe(40000.0)
        ->and($total(['sales_id' => (string) $this->sari->id]))->toBe(140000.0)
        // Impossible dates are ignored.
        ->and($total(['date_from' => '2026-02-30']))->toBe(240000.0);

    expect($this->get(route('billing.payments', ['deposit' => 'held']))->viewData('page')['props']['payments']['total'])->toBe(1);
});

test('the payment trend is daily for short ranges and monthly otherwise', function () {
    $this->get(route('billing.payments', ['date_from' => '2026-11-01', 'date_to' => '2026-11-30']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('monitor.trend.granularity', 'day')
            ->has('monitor.trend.points', 30)
            ->where('monitor.trend.points.8.from', '2026-11-09')
            ->where('monitor.trend.points.8.cash', 100000)
            ->where('monitor.trend.points.9.cash', 0));

    $this->get(route('billing.payments'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('monitor.trend.granularity', 'month')
            ->has('monitor.trend.points', 12)
            ->where('monitor.trend.points.0.from', '2025-12-01')
            ->where('monitor.trend.points.11.to', '2026-11-15')
            ->where('monitor.trend.points.11.cash', 100000)
            ->where('monitor.trend.points.10.cash', 40000)
            ->where('monitor.trend.points.9.midtrans', 100000));
});
