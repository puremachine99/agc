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

function createRecapInvoice(?User $collector, string $status = 'unpaid', int $amount = 100000): Invoice
{
    $package = Package::create(['name' => 'Paket Test', 'price' => $amount, 'is_active' => true]);

    $client = Client::create([
        'sales_id' => Sales::factory()->create()->id,
        'package_id' => $package->id,
        'name' => 'Client Recap',
        'status' => 'active',
        'billing_due_day' => 15,
        'joined_at' => now(),
    ]);

    if ($collector) {
        $list = CollectorList::create(['name' => 'List '.$collector->name, 'collector_id' => $collector->id]);
        $client->update(['collector_list_id' => $list->id]);
    }

    return Invoice::create([
        'client_id' => $client->id,
        'period_month' => 8,
        'period_year' => 2026,
        'amount' => $amount,
        'status' => $status,
        'due_date' => '2026-08-15',
        'paid_at' => $status === 'paid' ? '2026-08-10' : null,
    ]);
}

beforeEach(fn () => Carbon::setTestNow('2026-08-20'));

test('the recap groups the period invoices and cash deposits per collector', function () {
    $andi = User::factory()->create(['name' => 'Andi', 'roles' => ['collector']]);
    $budi = User::factory()->create(['name' => 'Budi', 'roles' => ['collector']]);

    $paid = createRecapInvoice($andi, 'paid');
    createRecapInvoice($andi, 'unpaid', 150000);
    createRecapInvoice($budi, 'unpaid');
    createRecapInvoice(null, 'unpaid');

    Payment::create([
        'invoice_id' => $paid->id,
        'collector_id' => $andi->id,
        'method' => 'cash',
        'amount' => 100000,
        'paid_at' => '2026-08-10',
    ]);

    $this->actingAs(User::factory()->create(['roles' => ['admin']]))
        ->get(route('collector.recap', ['year' => 2026, 'month' => 8]))
        ->assertInertia(fn (Assert $page) => $page
            ->component('collector/Recap')
            ->where('selectedMonth', 8)
            ->has('rows', 3)
            ->where('rows.0.collector_name', 'Andi')
            ->where('rows.0.invoices_count', 2)
            ->where('rows.0.paid_count', 1)
            ->where('rows.0.unpaid_total', 150000)
            ->where('rows.0.cash_total', 100000)
            ->where('rows.1.collector_name', 'Budi')
            ->where('rows.1.unpaid_count', 1)
            ->where('rows.2.collector_name', 'Belum ditugaskan')
            ->where('rows.2.collector_id', null),
        );
});

test('the recap defaults to the current period', function () {
    $this->actingAs(User::factory()->create(['roles' => ['admin']]))
        ->get(route('collector.recap'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('selectedYear', 2026)
            ->where('selectedMonth', 8),
        );
});

test('invoices from another period are left out of the recap', function () {
    $collector = User::factory()->create(['roles' => ['collector']]);
    createRecapInvoice($collector);

    $this->actingAs(User::factory()->create(['roles' => ['admin']]))
        ->get(route('collector.recap', ['year' => 2026, 'month' => 7]))
        ->assertInertia(fn (Assert $page) => $page->has('rows', 0));
});

test('a collector only sees their own recap row', function () {
    $andi = User::factory()->create(['name' => 'Andi', 'roles' => ['collector']]);
    $budi = User::factory()->create(['name' => 'Budi', 'roles' => ['collector']]);

    createRecapInvoice($andi);
    createRecapInvoice($budi);
    createRecapInvoice(null);

    $this->actingAs($andi)
        ->get(route('collector.recap', ['year' => 2026, 'month' => 8]))
        ->assertInertia(fn (Assert $page) => $page
            ->has('rows', 1)
            ->where('rows.0.collector_name', 'Andi'),
        );
});

test('the recap leaves out Rp0 bills and backfilled data lama, and owes only the balance', function () {
    $andi = User::factory()->create(['name' => 'Andi', 'roles' => ['collector']]);

    $partly = createRecapInvoice($andi, 'unpaid', 150000);
    createRecapInvoice($andi, 'unpaid', 0);
    $old = createRecapInvoice($andi, 'paid');

    Payment::create(['invoice_id' => $partly->id, 'collector_id' => $andi->id, 'method' => 'cash', 'amount' => 50000, 'paid_at' => '2026-08-12']);
    Payment::create(['invoice_id' => $old->id, 'collector_id' => $andi->id, 'method' => 'cash', 'amount' => 100000, 'is_history' => true, 'paid_at' => '2026-08-10']);

    $this->actingAs(User::factory()->create(['roles' => ['admin']]))
        ->get(route('collector.recap', ['year' => 2026, 'month' => 8]))
        ->assertInertia(fn (Assert $page) => $page
            ->has('rows', 1)
            ->where('rows.0.invoices_count', 2)
            ->where('rows.0.unpaid_total', 100000)
            ->where('rows.0.cash_count', 1)
            ->where('rows.0.cash_total', 50000),
        );
});

test('the recap shows the month cash per day, what reached the office, and the deposits received', function () {
    $andi = User::factory()->create(['name' => 'Andi', 'roles' => ['collector']]);
    $admin = User::factory()->create(['name' => 'Bos', 'roles' => ['admin']]);
    $invoice = createRecapInvoice($andi, 'paid');
    $other = createRecapInvoice($andi);

    Payment::create(['invoice_id' => $invoice->id, 'collector_id' => $andi->id, 'method' => 'cash', 'amount' => 100000, 'paid_at' => '2026-08-10 09:00', 'deposited_at' => '2026-08-11 08:00', 'deposit_received_by' => $admin->id]);
    Payment::create(['invoice_id' => $other->id, 'collector_id' => $andi->id, 'method' => 'cash', 'amount' => 30000, 'paid_at' => '2026-08-12 10:00', 'reference' => 'cicilan']);

    $this->actingAs($admin)
        ->get(route('collector.recap', ['year' => 2026, 'month' => 8]))
        ->assertInertia(fn (Assert $page) => $page
            ->has('daily', 31)
            ->where('daily.9.deposited', 100000)
            ->where('daily.11.held', 30000)
            ->where('rows.0.cash_total', 130000)
            ->where('rows.0.cash_deposited', 100000)
            ->where('rows.0.held_total', 30000)
            // 100.000 of the paid bill + 30.000 towards the other, of 200.000 billed.
            ->where('rows.0.collected_total', 130000)
            ->where('rows.0.rate', 65)
            ->where('undeposited.0.payments.0.amount', 30000)
            ->where('undeposited.0.payments.0.client', 'Client Recap')
            ->where('undeposited.0.payments.0.reference', 'cicilan')
            ->has('deposits', 1)
            ->where('deposits.0.received_by', 'Bos')
            ->where('deposits.0.total', 100000));
});

test('an admin narrows the recap to one collector, a collector cannot pick another', function () {
    $andi = User::factory()->create(['name' => 'Andi', 'roles' => ['collector']]);
    $budi = User::factory()->create(['name' => 'Budi', 'roles' => ['collector']]);
    createRecapInvoice($andi);
    createRecapInvoice($budi);

    $this->actingAs(User::factory()->create(['roles' => ['admin']]))
        ->get(route('collector.recap', ['year' => 2026, 'month' => 8, 'collector' => (string) $budi->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('selectedCollector', $budi->id)
            ->has('rows', 1)
            ->where('rows.0.collector_name', 'Budi')
            ->has('collectorOptions', 2));

    $this->actingAs($andi)
        ->get(route('collector.recap', ['year' => 2026, 'month' => 8, 'collector' => (string) $budi->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('selectedCollector', null)
            ->has('rows', 1)
            ->where('rows.0.collector_name', 'Andi')
            ->where('collectorOptions', []));
});
