<?php

use App\Models\Client;
use App\Models\CollectorList;
use App\Models\Invoice;
use App\Models\Package;
use App\Models\Payment;
use App\Models\Sales;
use App\Models\SalesCommissionRule;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

function createCollectorReminderInvoice(string $dueDate, string $status = 'unpaid', ?User $collector = null): Invoice
{
    $package = Package::create([
        'name' => 'Paket Test',
        'price' => 100000,
        'is_active' => true,
    ]);

    $sales = Sales::factory()->create();

    $client = Client::create([
        'sales_id' => $sales->id,
        'package_id' => $package->id,
        'name' => 'Client '.$dueDate,
        'status' => 'active',
        'billing_due_day' => 15,
        'joined_at' => now(),
    ]);

    if ($collector) {
        $list = CollectorList::create(['name' => 'List Test', 'collector_id' => $collector->id]);
        $client->update(['collector_list_id' => $list->id]);
    }

    return Invoice::create([
        'client_id' => $client->id,
        'period_month' => 8,
        'period_year' => 2026,
        'amount' => 100000,
        'status' => $status,
        'due_date' => $dueDate,
        'paid_at' => $status === 'paid' ? now() : null,
    ]);
}

test('an invoice due in 2 days appears in the collector reminder list', function () {
    $collector = User::factory()->create(['roles' => ['collector']]);
    createCollectorReminderInvoice(now()->addDays(2)->toDateString(), collector: $collector);

    $this->actingAs($collector)
        ->get(route('collector.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('collector/Index')
            ->has('invoices.data', 1),
        );
});

test('an invoice due in 10 days does not appear in the collector reminder list', function () {
    $collector = User::factory()->create(['roles' => ['collector']]);
    createCollectorReminderInvoice(now()->addDays(10)->toDateString(), collector: $collector);

    $this->actingAs($collector)
        ->get(route('collector.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('collector/Index')
            ->has('invoices.data', 0),
        );
});

test('an overdue invoice still appears in the collector reminder list', function () {
    $collector = User::factory()->create(['roles' => ['collector']]);
    createCollectorReminderInvoice(now()->subDays(3)->toDateString(), collector: $collector);

    $this->actingAs($collector)
        ->get(route('collector.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('collector/Index')
            ->has('invoices.data', 1),
        );
});

test('a paid invoice does not appear in the collector reminder list', function () {
    $collector = User::factory()->create(['roles' => ['collector']]);
    createCollectorReminderInvoice(now()->toDateString(), 'paid', collector: $collector);

    $this->actingAs($collector)
        ->get(route('collector.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('collector/Index')
            ->has('invoices.data', 0),
        );
});

test('a collector does not see invoices assigned to someone else', function () {
    $collector = User::factory()->create(['roles' => ['collector']]);
    $otherCollector = User::factory()->create(['roles' => ['collector']]);
    createCollectorReminderInvoice(now()->addDays(1)->toDateString(), collector: $otherCollector);

    $this->actingAs($collector)
        ->get(route('collector.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('collector/Index')
            ->has('invoices.data', 0),
        );
});

test('an admin sees every invoice that needs collecting regardless of assignment', function () {
    $collector = User::factory()->create(['roles' => ['collector']]);
    createCollectorReminderInvoice(now()->addDays(1)->toDateString(), collector: $collector);
    createCollectorReminderInvoice(now()->addDays(2)->toDateString());

    $this->actingAs(User::factory()->create(['roles' => ['admin']]))
        ->get(route('collector.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('collector/Index')
            ->has('invoices.data', 2),
        );
});

test('the overview covers every assigned bill, not just the due-soon list', function () {
    $collector = User::factory()->create(['roles' => ['collector']]);
    createCollectorReminderInvoice(now()->addDays(10)->toDateString(), collector: $collector);
    $paid = createCollectorReminderInvoice(now()->toDateString(), 'paid', collector: $collector);
    // "Paid" is money actually received, as on the Invoice page.
    Payment::create(['invoice_id' => $paid->id, 'collector_id' => $collector->id, 'method' => 'cash', 'amount' => 100000, 'paid_at' => now()]);

    $this->actingAs($collector)
        ->get(route('collector.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('collector/Index')
            ->has('invoices.data', 0)
            ->where('monitor.summary.count', 2)
            ->where('monitor.summary.paid_count', 1)
            ->where('monitor.summary.paid', 100000)
            ->where('monitor.summary.outstanding', 100000),
        );
});
test('a pure collector earns no commission, so no estimate is shown', function () {
    $collector = User::factory()->create(['roles' => ['collector']]);
    createCollectorReminderInvoice(now()->toDateString(), collector: $collector);

    $this->actingAs($collector)
        ->get(route('collector.index'))
        ->assertInertia(fn (Assert $page) => $page->where('stats.estimated_commission', null));
});

test('a sales collecting sees only their own estimated commission, by the commission rules', function () {
    $kepalaUser = User::factory()->create(['roles' => ['sales']]);
    $kepala = Sales::factory()->create(['user_id' => $kepalaUser->id]);
    $referral = Sales::factory()->referralOf($kepala)->create();
    $stranger = Sales::factory()->create();

    SalesCommissionRule::create(['sales_id' => $kepala->id, 'type' => 'self', 'first_join_amount' => 0, 'monthly_amount' => 15000]);
    SalesCommissionRule::create(['sales_id' => $referral->id, 'type' => 'self', 'first_join_amount' => 0, 'monthly_amount' => 10000]);
    SalesCommissionRule::create(['sales_id' => $stranger->id, 'type' => 'self', 'first_join_amount' => 0, 'monthly_amount' => 99000]);

    $package = Package::create(['name' => 'Paket Test', 'price' => 100000, 'is_active' => true]);
    $list = CollectorList::create(['name' => 'List Test', 'collector_id' => $kepalaUser->id]);

    foreach ([$kepala, $referral, $stranger] as $index => $sales) {
        $client = Client::create([
            'sales_id' => $sales->id,
            'package_id' => $package->id,
            'collector_list_id' => $list->id,
            'name' => "Client {$index}",
            'status' => 'active',
            'billing_due_day' => 15,
            'joined_at' => now(),
        ]);
        Invoice::create([
            'client_id' => $client->id,
            'period_month' => 8,
            'period_year' => 2026,
            'amount' => 100000,
            'status' => 'unpaid',
            'due_date' => now(),
        ]);
    }

    // Own client Rp15.000 + share of the referral's client (15.000 − 10.000);
    // the stranger's client earns the kepala nothing.
    $this->actingAs($kepalaUser)
        ->get(route('collector.index'))
        ->assertInertia(fn (Assert $page) => $page->where('stats.estimated_commission', 20000));
});

test('a client\'s first bill is flagged as first join, later bills are not', function () {
    $collector = User::factory()->create(['roles' => ['collector']]);
    $first = createCollectorReminderInvoice(now()->toDateString(), collector: $collector);
    $second = Invoice::create([
        'client_id' => $first->client_id,
        'period_month' => 9,
        'period_year' => 2026,
        'amount' => 100000,
        'status' => 'unpaid',
        'due_date' => now(),
    ]);

    $this->actingAs($collector)
        ->get(route('collector.index', ['view' => 'any']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('firstJoinInvoiceIds', [$first->id])
            ->missing('firstJoinInvoiceIds.1'));

    expect($second->id)->not->toBe($first->id);
});

test('what is still owed is the balance after partial payments, like the invoice page', function () {
    $collector = User::factory()->create(['roles' => ['collector']]);
    $invoice = createCollectorReminderInvoice(now()->toDateString(), collector: $collector);
    Payment::create(['invoice_id' => $invoice->id, 'collector_id' => $collector->id, 'method' => 'cash', 'amount' => 40000, 'paid_at' => now()]);

    $this->actingAs($collector)
        ->get(route('collector.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('monitor.summary.outstanding', 60000)
            ->where('invoices.data.0.paid_amount', 40000));
});
test('collector stats show cash taken this month and still held, without backfilled data lama', function () {
    $collector = User::factory()->create(['roles' => ['collector']]);
    $invoice = createCollectorReminderInvoice(now()->toDateString(), 'paid', collector: $collector);
    Payment::create(['invoice_id' => $invoice->id, 'collector_id' => $collector->id, 'method' => 'cash', 'amount' => 60000, 'paid_at' => now()]);
    Payment::create(['invoice_id' => $invoice->id, 'collector_id' => $collector->id, 'method' => 'cash', 'amount' => 40000, 'paid_at' => now(), 'deposited_at' => now()]);
    // Entered by an admin through Input Riwayat: never in the collector's hands.
    Payment::create(['invoice_id' => $invoice->id, 'collector_id' => $collector->id, 'method' => 'cash', 'amount' => 999000, 'is_history' => true, 'paid_at' => now()]);

    $this->actingAs($collector)
        ->get(route('collector.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('collector/Index')
            ->where('stats.cash_this_month', 100000)
            ->where('stats.held_cash', 60000),
        );
});
test('the paid view lists the collector\'s own paid bills', function () {
    $collector = User::factory()->create(['roles' => ['collector']]);
    $paid = createCollectorReminderInvoice(now()->subDays(2)->toDateString(), 'paid', $collector);
    createCollectorReminderInvoice(now()->addDay()->toDateString(), 'unpaid', $collector);
    createCollectorReminderInvoice(now()->subDays(2)->toDateString(), 'paid');

    $this->actingAs($collector)
        ->get(route('collector.index', ['view' => 'paid']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('filters.view', 'paid')
            ->has('invoices.data', 1)
            ->where('invoices.data.0.id', $paid->id),
        );
});
test('a collector can switch to every unpaid invoice, not just the ones due soon', function () {
    $collector = User::factory()->create(['roles' => ['collector']]);
    createCollectorReminderInvoice(now()->addDays(10)->toDateString(), collector: $collector);

    $this->actingAs($collector)
        ->get(route('collector.index', ['view' => 'unpaid']))
        ->assertInertia(fn (Assert $page) => $page
            ->component('collector/Index')
            ->where('filters.view', 'unpaid')
            ->has('invoices.data', 1)
            ->has('invoices.data.0.client.village'),
        );
});
test('a Rp0 bill of a free package is not something to collect', function () {
    $collector = User::factory()->create(['roles' => ['collector']]);
    $free = createCollectorReminderInvoice(now()->subDays(5)->toDateString(), collector: $collector);
    $free->update(['amount' => 0]);
    createCollectorReminderInvoice(now()->subDays(3)->toDateString(), collector: $collector);

    $this->actingAs($collector)
        ->get(route('collector.index', ['view' => 'any']))
        ->assertInertia(fn (Assert $page) => $page
            ->has('invoices.data', 1)
            ->where('invoices.data.0.amount', 100000)
            ->where('monitor.summary.count', 1),
        );
});
test('a collector narrows the list and overview to one billing period, village and sales', function () {
    $collector = User::factory()->create(['roles' => ['collector']]);
    $october = createCollectorReminderInvoice('2026-10-15', collector: $collector);
    $october->update(['period_month' => 10]);
    $october->client->update(['village' => 'Rejosari']);
    $november = createCollectorReminderInvoice('2026-11-15', collector: $collector);
    $november->update(['period_month' => 11]);
    $november->client->update(['village' => 'Gledug']);

    $this->actingAs($collector)
        ->get(route('collector.index', ['view' => 'unpaid', 'period' => '2026-10']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('filters.period', '2026-10')
            ->has('invoices.data', 1)
            ->where('invoices.data.0.id', $october->id)
            ->where('monitor.summary.count', 1)
            ->where('filterOptions.periods', ['2026-11', '2026-10']));

    $this->actingAs($collector)
        ->get(route('collector.index', ['view' => 'unpaid', 'village' => 'Gledug']))
        ->assertInertia(fn (Assert $page) => $page
            ->has('invoices.data', 1)
            ->where('invoices.data.0.id', $november->id)
            // The village breakdown ignores the village pick, so the others stay clickable.
            ->has('villages', 2));

    $this->actingAs($collector)
        ->get(route('collector.index', ['view' => 'unpaid', 'sales_id' => (string) $october->client->sales_id]))
        ->assertInertia(fn (Assert $page) => $page
            ->has('invoices.data', 1)
            ->where('invoices.data.0.id', $october->id));

    $this->actingAs($collector)
        ->get(route('collector.index', ['period' => 'bogus', 'view' => 'bogus']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('filters.period', null)
            ->where('filters.view', 'due'));
});

test('the aging pick narrows the list to bills that late, and search finds a client by name or ID', function () {
    $collector = User::factory()->create(['roles' => ['collector']]);
    $recent = createCollectorReminderInvoice(now()->subDays(5)->toDateString(), collector: $collector);
    $old = createCollectorReminderInvoice(now()->subDays(45)->toDateString(), collector: $collector);
    $old->client->update(['name' => 'Pak Lama']);

    $this->actingAs($collector)
        ->get(route('collector.index', ['view' => 'unpaid', 'aging' => 'd60']))
        ->assertInertia(fn (Assert $page) => $page
            ->has('invoices.data', 1)
            ->where('invoices.data.0.id', $old->id));

    $this->actingAs($collector)
        ->get(route('collector.index', ['view' => 'unpaid', 'search' => 'lama']))
        ->assertInertia(fn (Assert $page) => $page->has('invoices.data', 1)->where('invoices.data.0.id', $old->id));

    $this->actingAs($collector)
        ->get(route('collector.index', ['view' => 'unpaid', 'search' => (string) $recent->client_id]))
        ->assertInertia(fn (Assert $page) => $page->where('invoices.data.0.id', $recent->id));
});

test('a collector cannot narrow to another collector, only someone seeing every list can', function () {
    $collector = User::factory()->create(['roles' => ['collector']]);
    $other = User::factory()->create(['roles' => ['collector']]);
    createCollectorReminderInvoice(now()->toDateString(), collector: $other);

    $this->actingAs($collector)
        ->get(route('collector.index', ['collector' => (string) $other->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('filters.collector', null)
            ->has('invoices.data', 0)
            ->where('filterOptions.collectors', []));
});

test('each bill shows what the sales earns from it: an estimate when unpaid, the commission on record when paid', function () {
    $user = User::factory()->create(['roles' => ['sales']]);
    $sales = Sales::factory()->create(['user_id' => $user->id]);
    SalesCommissionRule::create(['sales_id' => $sales->id, 'type' => 'self', 'first_join_amount' => 50000, 'monthly_amount' => 10000]);

    $package = Package::create(['name' => 'Paket Test', 'price' => 100000, 'is_active' => true]);
    $list = CollectorList::create(['name' => 'List', 'collector_id' => $user->id]);
    $client = Client::create(['sales_id' => $sales->id, 'package_id' => $package->id, 'collector_list_id' => $list->id, 'name' => 'Client A', 'status' => 'active', 'billing_due_day' => 15, 'joined_at' => '2026-01-01']);

    // First bill of the client: monthly + first join. The second is a plain monthly.
    $first = Invoice::create(['client_id' => $client->id, 'period_month' => 7, 'period_year' => 2026, 'amount' => 100000, 'status' => 'unpaid', 'due_date' => now()]);
    $second = Invoice::create(['client_id' => $client->id, 'period_month' => 8, 'period_year' => 2026, 'amount' => 100000, 'status' => 'unpaid', 'due_date' => now()]);

    $this->actingAs($user)
        ->get(route('collector.index', ['view' => 'unpaid']))
        ->assertInertia(fn (Assert $page) => $page
            ->where("commissionByInvoice.{$first->id}.amount", 60000)
            ->where("commissionByInvoice.{$first->id}.earned", false)
            ->where("commissionByInvoice.{$second->id}.amount", 10000)
            ->where('stats.estimated_commission', 70000));

    // Once paid, the figure is what was actually credited.
    $this->actingAs($user)->post(route('billing.invoices.pay-cash', $first), ['items' => [['invoice_id' => $first->id, 'amount' => 100000]]]);

    $this->actingAs($user)
        ->get(route('collector.index', ['view' => 'any']))
        ->assertInertia(fn (Assert $page) => $page
            ->where("commissionByInvoice.{$first->id}.earned", true)
            ->where("commissionByInvoice.{$first->id}.amount", 60000)
            // The client's first join is already credited: the next bill is only monthly.
            ->where("commissionByInvoice.{$second->id}.amount", 10000)
            ->where("commissionByInvoice.{$second->id}.earned", false));
});

test('a collector who is not a sales gets no commission column data', function () {
    $collector = User::factory()->create(['roles' => ['collector']]);
    createCollectorReminderInvoice(now()->toDateString(), collector: $collector);

    $this->actingAs($collector)
        ->get(route('collector.index'))
        ->assertInertia(fn (Assert $page) => $page->where('commissionByInvoice', null));
});

test('a collector narrows the list to one client, and the client options stay complete while one is picked', function () {
    $collector = User::factory()->create(['roles' => ['collector']]);
    $ani = createCollectorReminderInvoice(now()->toDateString(), collector: $collector);
    $ani->client->update(['name' => 'Ani', 'village' => 'Gledug']);
    $budi = createCollectorReminderInvoice(now()->toDateString(), collector: $collector);
    $budi->client->update(['name' => 'Budi']);
    // Someone else's client never shows up.
    createCollectorReminderInvoice(now()->toDateString(), collector: User::factory()->create(['roles' => ['collector']]));

    $this->actingAs($collector)
        ->get(route('collector.index', ['view' => 'unpaid', 'client' => (string) $budi->client_id]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('filters.client', $budi->client_id)
            ->has('invoices.data', 1)
            ->where('invoices.data.0.id', $budi->id)
            ->where('monitor.summary.count', 1)
            // Picking a client does not hide the others from the picker.
            ->has('filterOptions.clients', 2)
            ->where('filterOptions.clients.0', ['id' => $ani->client_id, 'name' => 'Ani', 'village' => 'Gledug']));

    $this->actingAs($collector)
        ->get(route('collector.index', ['client' => 'bogus']))
        ->assertInertia(fn (Assert $page) => $page->where('filters.client', null));
});
