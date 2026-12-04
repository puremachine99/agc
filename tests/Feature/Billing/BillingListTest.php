<?php

use App\Models\Client;
use App\Models\CollectorList;
use App\Models\Commission;
use App\Models\Invoice;
use App\Models\Package;
use App\Models\Payment;
use App\Models\Sales;
use App\Models\SalesCommissionRule;
use App\Models\User;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->travelTo(Carbon::create(2026, 11, 15, 10));
    $this->actingAs(User::factory()->create(['roles' => ['admin']]));
});

function listClient(string $name, ?Sales $sales = null, ?CollectorList $list = null): Client
{
    return Client::create([
        'sales_id' => ($sales ?? Sales::factory()->create())->id,
        'package_id' => Package::firstOrCreate(['name' => 'Paket List'], ['price' => 100000, 'is_active' => true])->id,
        'collector_list_id' => $list?->id,
        'name' => $name,
        'status' => 'active',
        'billing_due_day' => 10,
        'joined_at' => '2026-01-01',
    ]);
}

function listInvoice(Client $client, int $month, string $status = 'unpaid', int $amount = 100000): Invoice
{
    return Invoice::create([
        'client_id' => $client->id,
        'period_month' => $month,
        'period_year' => 2026,
        'amount' => $amount,
        'status' => $status,
        'due_date' => Carbon::create(2026, $month, 10),
        'paid_at' => $status === 'paid' ? Carbon::create(2026, $month, 9) : null,
    ]);
}

test('the invoice list is paginated on the server, newest period first', function () {
    $client = listClient('Budi');

    foreach (range(1, 11) as $month) {
        listInvoice($client, $month);
    }

    $this->get(route('billing.invoices', ['per_page' => 10]))
        ->assertInertia(fn (Assert $page) => $page
            ->component('billing/Invoices')
            ->has('invoices.data', 10)
            ->where('invoices.total', 11)
            ->where('invoices.last_page', 2)
            ->where('invoices.data.0.period_month', 11)
            ->where('filters.sort', 'period')
            ->where('filters.direction', 'desc')
            ->has('filterOptions.periods', 11));

    $this->get(route('billing.invoices', ['per_page' => 10, 'page' => 2]))
        ->assertInertia(fn (Assert $page) => $page
            ->has('invoices.data', 1)
            ->where('invoices.data.0.period_month', 1));
});

test('invoice filters and search narrow the list in the database', function () {
    $collector = User::factory()->create(['roles' => ['collector'], 'name' => 'Yanti']);
    $list = CollectorList::create(['name' => 'List Barat', 'collector_id' => $collector->id]);
    $sari = Sales::factory()->create(['name' => 'Sari']);

    $budi = listClient('Budi', $sari, $list);
    $ani = listClient('Ani');

    listInvoice($budi, 10, 'paid');
    listInvoice($budi, 11);
    listInvoice($ani, 11, 'paid');

    $count = fn (array $query) => $this->get(route('billing.invoices', $query))->viewData('page')['props']['invoices']['total'];

    expect($count(['status' => 'paid']))->toBe(2)
        ->and($count(['period' => '2026-11']))->toBe(2)
        ->and($count(['sales_id' => $sari->id]))->toBe(2)
        ->and($count(['collector' => (string) $collector->id]))->toBe(2)
        ->and($count(['collector' => 'unassigned']))->toBe(1)
        ->and($count(['search' => 'ani']))->toBe(1)
        ->and($count(['search' => 'sari']))->toBe(2)
        ->and($count(['search' => (string) $ani->id]))->toBe(1)
        ->and($count(['status' => 'paid', 'period' => '2026-11']))->toBe(1)
        // Tampered values are ignored instead of failing.
        ->and($count(['status' => 'bogus', 'period' => '2026-13', 'sort' => 'password', 'per_page' => 9999]))->toBe(3);
});

test('invoices can be sorted by a related name', function () {
    listInvoice(listClient('Citra'), 11);
    listInvoice(listClient('Ani'), 11);
    listInvoice(listClient('Budi'), 11);

    $this->get(route('billing.invoices', ['sort' => 'client', 'direction' => 'asc']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('invoices.data.0.client.name', 'Ani')
            ->where('invoices.data.1.client.name', 'Budi')
            ->where('invoices.data.2.client.name', 'Citra'));
});

test('this month stats ignore the table filters', function () {
    $client = listClient('Budi');
    listInvoice($client, 11, 'paid', 150000);
    listInvoice(listClient('Ani'), 11, 'unpaid', 100000);
    listInvoice($client, 10, 'unpaid', 999999);

    $this->get(route('billing.invoices', ['status' => 'unpaid']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('stats.count', 2)
            ->where('stats.total', 250000)
            ->where('stats.paid_total', 150000)
            ->where('stats.unpaid_total', 100000));
});

test('the payment list is paginated, filterable by method and searchable', function () {
    $client = listClient('Budi');

    foreach (range(1, 3) as $month) {
        $invoice = listInvoice($client, $month, 'paid');
        Payment::create([
            'invoice_id' => $invoice->id,
            'method' => $month === 3 ? 'transfer' : 'cash',
            'amount' => 100000,
            'reference' => $month === 3 ? 'BCA-778' : null,
            'paid_at' => Carbon::create(2026, $month, 9),
        ]);
    }

    $this->get(route('billing.payments', ['per_page' => 10]))
        ->assertInertia(fn (Assert $page) => $page
            ->has('payments.data', 3)
            ->where('payments.data.0.invoice.period_month', 3)
            ->where('stats.total', 300000)
            ->where('stats.cash', 200000)
            ->where('stats.transfer', 100000));

    $this->get(route('billing.payments', ['method' => 'cash']))
        ->assertInertia(fn (Assert $page) => $page->where('payments.total', 2));

    $this->get(route('billing.payments', ['search' => 'bca-778']))
        ->assertInertia(fn (Assert $page) => $page->where('payments.total', 1));

    $this->get(route('billing.payments', ['sort' => 'period', 'direction' => 'asc']))
        ->assertInertia(fn (Assert $page) => $page->where('payments.data.0.invoice.period_month', 1));
});

test('the invoice page shows what next month should bill across active clients', function () {
    listClient('Ani');
    $prepaid = listClient('Budi');
    listInvoice($prepaid, 12, 'paid', 90000);

    $inactive = listClient('Citra');
    $inactive->update(['status' => 'inactive']);

    $this->get(route('billing.invoices'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('nextMonth.year', 2026)
            ->where('nextMonth.month', 12)
            ->where('nextMonth.client_count', 2)
            // Ani at her package price, Budi at the invoice he already prepaid.
            ->where('nextMonth.total', 190000)
            ->where('nextMonth.prepaid_total', 90000));
});

test('an admin generates this month\'s missing invoices from the page, and pressing it again creates none', function () {
    $billed = listClient('Ani');
    listInvoice($billed, 11, 'paid');
    $unbilled = listClient('Budi');
    $inactive = listClient('Citra');
    $inactive->update(['status' => 'inactive']);

    $this->get(route('billing.invoices'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('generation.current_year', 2026)
            ->where('generation.current_month', 11)
            ->where('generation.current_missing', 1)
            ->where('generation.years', [2026]));

    $this->getJson(route('billing.invoices.generate-preview', ['year' => 2026, 'month' => 11]))
        ->assertOk()
        ->assertJsonPath('missing_count', 1)
        ->assertJsonPath('missing_total', 100000);

    $this->post(route('billing.invoices.generate'), ['year' => 2026, 'month' => 11])->assertRedirect()->assertSessionHasNoErrors();
    $this->post(route('billing.invoices.generate'), ['year' => 2026, 'month' => 11])->assertRedirect()->assertSessionHasNoErrors();

    expect(Invoice::where('period_month', 11)->count())->toBe(2)
        ->and(Invoice::where('client_id', $unbilled->id)->where('period_month', 11)->sole()->status)->toBe('unpaid')
        ->and(Invoice::where('client_id', $billed->id)->sole()->status)->toBe('paid')
        ->and(Invoice::where('client_id', $inactive->id)->exists())->toBeFalse();
});
test('any month from the first installation year up to this year can be billed, but not a later year', function () {
    listClient('Ani');

    foreach ([['year' => 2027, 'month' => 1], ['year' => 2025, 'month' => 12], ['year' => 2026, 'month' => 13], ['year' => 'bogus']] as $period) {
        $this->post(route('billing.invoices.generate'), $period)->assertSessionHasErrors();
    }

    $this->post(route('billing.invoices.generate'), ['year' => 2026, 'month' => 3])->assertSessionHasNoErrors();

    expect(Invoice::pluck('period_month')->all())->toBe([3]);
});

test('a whole year bills each client only for the months after their installation, without doubles', function () {
    // Joined 1 Jan: first billed in February.
    $early = listClient('Awal');
    // Joined 20 Sep: first billed in October, due on the 20th.
    $late = listClient('Telat');
    $late->update(['joined_at' => '2026-09-20']);
    // Already has May; that month is left alone.
    listInvoice($early, 5, 'paid');

    $this->getJson(route('billing.invoices.generate-preview', ['year' => 2026]))
        ->assertOk()
        // "Today" is 15 Nov: the whole year stops at November.
        ->assertJsonCount(11, 'months')
        ->assertJsonPath('missing_count', 9 + 2)
        ->assertJsonPath('months.0.missing_count', 0)
        ->assertJsonPath('months.1.missing_count', 1)
        ->assertJsonPath('months.4.missing_count', 0)
        ->assertJsonPath('months.8.missing_count', 1)
        ->assertJsonPath('months.9.missing_count', 2)
        ->assertJsonPath('months.10.missing_count', 2);

    $this->post(route('billing.invoices.generate'), ['year' => 2026])->assertSessionHasNoErrors();
    $this->post(route('billing.invoices.generate'), ['year' => 2026])->assertSessionHasNoErrors();

    $months = fn (Client $client) => Invoice::where('client_id', $client->id)->orderBy('period_month')->pluck('period_month')->all();

    expect($months($early))->toBe(range(2, 11))
        ->and($months($late))->toBe([10, 11])
        ->and(Invoice::where('client_id', $late->id)->where('period_month', 10)->sole()->due_date->toDateString())->toBe('2026-10-20')
        ->and(Invoice::where('client_id', $early->id)->where('period_month', 5)->sole()->status)->toBe('paid');
});

test('december of this year is only billed when picked on its own, while a past year runs to december', function () {
    $client = listClient('Ani');
    $client->update(['joined_at' => '2025-06-01']);

    $this->post(route('billing.invoices.generate'), ['year' => 2025])->assertSessionHasNoErrors();
    $this->post(route('billing.invoices.generate'), ['year' => 2026, 'month' => 12])->assertSessionHasNoErrors();

    expect(Invoice::where('period_year', 2025)->pluck('period_month')->sort()->values()->all())->toBe(range(7, 12))
        ->and(Invoice::where('period_year', 2026)->pluck('period_month')->all())->toBe([12]);
});

test('the year list starts at the year the first client was installed', function () {
    listClient('Lama')->update(['joined_at' => '2024-06-01']);

    $this->get(route('billing.invoices'))
        ->assertInertia(fn (Assert $page) => $page->where('generation.years', [2026, 2025, 2024]));
});
test('a user without the permission can neither generate invoices nor see the button data', function () {
    listClient('Ani');
    $this->actingAs(User::factory()->create(['roles' => ['collector']]));

    $this->post(route('billing.invoices.generate'), ['year' => 2026, 'month' => 11])->assertForbidden();
    $this->getJson(route('billing.invoices.generate-preview', ['year' => 2026]))->assertForbidden();

    expect(Invoice::count())->toBe(0);
});

test('generation skips clients installed in the month being billed, and free packages', function () {
    // Postpaid: a client installed in November is first billed in December.
    $settled = listClient('Lama');
    $tooNew = listClient('Baru');
    $tooNew->update(['joined_at' => '2026-11-02']);
    $justInTime = listClient('Pas');
    $justInTime->update(['joined_at' => '2026-10-31']);
    $free = listClient('Gratis');
    $free->update(['package_id' => Package::create(['name' => 'Paket Gratis', 'price' => 0, 'is_active' => true])->id]);

    $this->getJson(route('billing.invoices.generate-preview', ['year' => 2026, 'month' => 11]))
        ->assertJsonPath('missing_count', 2)
        ->assertJsonPath('too_new_count', 1)
        ->assertJsonPath('free_count', 1);

    // The November joiner is billed from December.
    $this->getJson(route('billing.invoices.generate-preview', ['year' => 2026, 'month' => 12]))
        ->assertJsonPath('missing_count', 3);

    $this->post(route('billing.invoices.generate'), ['year' => 2026, 'month' => 11])->assertSessionHasNoErrors();

    expect(Invoice::pluck('client_id')->sort()->values()->all())->toBe([$settled->id, $justInTime->id]);
});

test('rp0 invoices are left out of the invoice list and totals', function () {
    listInvoice(listClient('Bayar'), 11);
    listInvoice(listClient('Gratis'), 11, 'paid', 0);

    $this->get(route('billing.invoices'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('invoices.total', 1)
            ->where('invoices.data.0.client.name', 'Bayar')
            ->where('stats.count', 1));
});

test('an admin edits an unpaid invoice amount and due date', function () {
    $invoice = listInvoice(listClient('Ani'), 11);

    $this->withSession(['auth.password_confirmed_at' => time()])
        ->put(route('billing.invoices.update', $invoice), ['amount' => 75000, 'due_date' => '2026-11-20'])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect($invoice->fresh()->amount)->toBe(75000.0)
        ->and($invoice->fresh()->due_date->toDateString())->toBe('2026-11-20');
});

test('a partly paid invoice must stay above what was already paid', function () {
    $partly = listInvoice(listClient('Cicil'), 11);
    Payment::create(['invoice_id' => $partly->id, 'method' => 'cash', 'amount' => 60000, 'paid_at' => now()]);

    $this->withSession(['auth.password_confirmed_at' => time()]);

    $this->put(route('billing.invoices.update', $partly), ['amount' => 60000, 'due_date' => '2026-11-10'])->assertSessionHasErrors('amount');
    $this->put(route('billing.invoices.update', $partly), ['amount' => 80000, 'due_date' => '2026-11-10'])->assertSessionHasNoErrors();

    expect($partly->fresh()->amount)->toBe(80000.0);
});

test('a paid invoice can be edited, its single payment following the new amount', function () {
    $paid = listInvoice(listClient('Lunas'), 11, 'paid');
    $payment = Payment::create(['invoice_id' => $paid->id, 'method' => 'cash', 'amount' => 100000, 'paid_at' => now()]);

    $this->withSession(['auth.password_confirmed_at' => time()])
        ->put(route('billing.invoices.update', $paid), ['amount' => 90000, 'due_date' => '2026-11-12'])
        ->assertSessionHasNoErrors();

    expect($paid->fresh())
        ->amount->toBe(90000.0)
        ->status->toBe('paid')
        ->due_date->toDateString()->toBe('2026-11-12')
        ->and($payment->fresh()->amount)->toBe(90000.0);
});

test('a paid invoice keeps its amount when its payment cannot follow', function () {
    $twoPayments = listInvoice(listClient('Dua'), 11, 'paid');
    Payment::create(['invoice_id' => $twoPayments->id, 'method' => 'cash', 'amount' => 50000, 'paid_at' => now()]);
    Payment::create(['invoice_id' => $twoPayments->id, 'method' => 'cash', 'amount' => 50000, 'paid_at' => now()]);

    $deposited = listInvoice(listClient('Setor'), 11, 'paid');
    Payment::create(['invoice_id' => $deposited->id, 'method' => 'cash', 'amount' => 100000, 'paid_at' => now(), 'deposited_at' => now()]);

    $this->withSession(['auth.password_confirmed_at' => time()]);

    $this->put(route('billing.invoices.update', $twoPayments), ['amount' => 90000, 'due_date' => '2026-11-10'])->assertSessionHasErrors('amount');
    $this->put(route('billing.invoices.update', $deposited), ['amount' => 90000, 'due_date' => '2026-11-10'])->assertSessionHasErrors('amount');
    // The due date alone can still be corrected.
    $this->put(route('billing.invoices.update', $twoPayments), ['amount' => 100000, 'due_date' => '2026-11-20'])->assertSessionHasNoErrors();

    expect($twoPayments->fresh()->amount)->toBe(100000.0)
        ->and($twoPayments->fresh()->due_date->toDateString())->toBe('2026-11-20')
        ->and($deposited->fresh()->amount)->toBe(100000.0);
});

test('a paid invoice can be deleted with its payment and unpaid commission', function () {
    $client = listClient('Lunas');
    $invoice = listInvoice($client, 11, 'paid');
    Payment::create(['invoice_id' => $invoice->id, 'method' => 'cash', 'amount' => 100000, 'paid_at' => now()]);
    Commission::create(['sales_id' => $client->sales_id, 'client_id' => $client->id, 'invoice_id' => $invoice->id, 'type' => 'monthly', 'amount' => 8000, 'status' => 'pending']);

    $this->withSession(['auth.password_confirmed_at' => time()])
        ->delete(route('billing.invoices.destroy', $invoice))
        ->assertSessionHasNoErrors();

    expect(Invoice::whereKey($invoice->id)->exists())->toBeFalse()
        ->and(Payment::count())->toBe(0)
        ->and(Commission::count())->toBe(0);
});

test('a paid invoice whose commission was already paid out, or whose cash was handed in, is not deleted', function () {
    $client = listClient('Komisi');
    $paidOut = listInvoice($client, 11, 'paid');
    Payment::create(['invoice_id' => $paidOut->id, 'method' => 'cash', 'amount' => 100000, 'paid_at' => now()]);
    Commission::create(['sales_id' => $client->sales_id, 'client_id' => $client->id, 'invoice_id' => $paidOut->id, 'type' => 'monthly', 'amount' => 8000, 'status' => 'paid']);

    $deposited = listInvoice(listClient('Setor'), 11, 'paid');
    Payment::create(['invoice_id' => $deposited->id, 'method' => 'cash', 'amount' => 100000, 'paid_at' => now(), 'deposited_at' => now()]);

    $this->withSession(['auth.password_confirmed_at' => time()]);

    $this->delete(route('billing.invoices.destroy', $paidOut))->assertSessionHasErrors('invoice');
    $this->delete(route('billing.invoices.destroy', $deposited))->assertSessionHasErrors('invoice');

    expect(Invoice::count())->toBe(2)->and(Payment::count())->toBe(2);
});

test('editing an invoice needs the permission', function () {
    $invoice = listInvoice(listClient('Ani'), 11);
    $this->actingAs(User::factory()->create(['roles' => ['collector']]))
        ->withSession(['auth.password_confirmed_at' => time()])
        ->put(route('billing.invoices.update', $invoice), ['amount' => 1000, 'due_date' => '2026-11-20'])
        ->assertForbidden();

    expect($invoice->fresh()->amount)->toBe(100000.0);
});

test('several invoices get the same new amount and due date at once', function () {
    $first = listInvoice(listClient('Ani'), 11);
    $second = listInvoice(listClient('Budi'), 11);
    $untouched = listInvoice(listClient('Citra'), 11);

    $this->withSession(['auth.password_confirmed_at' => time()])
        ->put(route('billing.invoices.bulk-update'), [
            'invoice_ids' => [$first->id, $second->id],
            'amount' => 120000,
            'due_date' => '2026-11-25',
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect($first->fresh()->amount)->toBe(120000.0)
        ->and($first->fresh()->due_date->toDateString())->toBe('2026-11-25')
        ->and($second->fresh()->amount)->toBe(120000.0)
        ->and($untouched->fresh()->amount)->toBe(100000.0);
});

test('a bulk edit leaves a field left empty as each invoice had it', function () {
    $first = listInvoice(listClient('Ani'), 11, amount: 100000);
    $second = listInvoice(listClient('Budi'), 11, amount: 150000);

    $this->withSession(['auth.password_confirmed_at' => time()])
        ->put(route('billing.invoices.bulk-update'), [
            'invoice_ids' => [$first->id, $second->id],
            'due_date' => '2026-12-01',
        ])
        ->assertSessionHasNoErrors();

    expect($first->fresh()->amount)->toBe(100000.0)
        ->and($second->fresh()->amount)->toBe(150000.0)
        ->and($second->fresh()->due_date->toDateString())->toBe('2026-12-01');
});

test('a bulk edit needs at least an amount or a due date', function () {
    $invoice = listInvoice(listClient('Ani'), 11);

    $this->withSession(['auth.password_confirmed_at' => time()])
        ->put(route('billing.invoices.bulk-update'), ['invoice_ids' => [$invoice->id]])
        ->assertSessionHasErrors(['amount', 'due_date']);
});

test('a bulk edit skips the invoices that cannot be changed and still changes the rest', function () {
    $ok = listInvoice(listClient('Ani'), 11);
    $partly = listInvoice(listClient('Budi'), 11);
    Payment::create(['invoice_id' => $partly->id, 'method' => 'cash', 'amount' => 70000, 'paid_at' => now()]);

    $this->withSession(['auth.password_confirmed_at' => time()])
        ->put(route('billing.invoices.bulk-update'), [
            'invoice_ids' => [$ok->id, $partly->id],
            'amount' => 50000,
        ])
        ->assertRedirect()
        ->assertInertiaFlash('toast.type', 'warning');

    expect($ok->fresh()->amount)->toBe(50000.0)
        ->and($partly->fresh()->amount)->toBe(100000.0);
});

test('several invoices are deleted at once, skipping one whose commission was paid out', function () {
    $first = listInvoice(listClient('Ani'), 11);
    $second = listInvoice(listClient('Budi'), 11, 'paid');
    Payment::create(['invoice_id' => $second->id, 'method' => 'cash', 'amount' => 100000, 'paid_at' => now()]);
    $locked = listInvoice(listClient('Citra'), 11, 'paid');
    Commission::create([
        'sales_id' => $locked->client->sales_id,
        'client_id' => $locked->client_id,
        'invoice_id' => $locked->id,
        'type' => 'monthly',
        'amount' => 10000,
        'status' => 'paid',
    ]);

    $this->withSession(['auth.password_confirmed_at' => time()])
        ->delete(route('billing.invoices.bulk-destroy'), [
            'invoice_ids' => [$first->id, $second->id, $locked->id],
        ])
        ->assertRedirect()
        ->assertInertiaFlash('toast.type', 'warning');

    expect(Invoice::find($first->id))->toBeNull()
        ->and(Invoice::find($second->id))->toBeNull()
        ->and(Payment::where('invoice_id', $second->id)->exists())->toBeFalse()
        ->and(Invoice::find($locked->id))->not->toBeNull();
});

test('bulk changes need the update or delete permission', function () {
    $invoice = listInvoice(listClient('Ani'), 11);
    $this->actingAs(User::factory()->create(['roles' => ['collector']]));

    $this->withSession(['auth.password_confirmed_at' => time()])
        ->put(route('billing.invoices.bulk-update'), ['invoice_ids' => [$invoice->id], 'amount' => 1])
        ->assertForbidden();

    $this->withSession(['auth.password_confirmed_at' => time()])
        ->delete(route('billing.invoices.bulk-destroy'), ['invoice_ids' => [$invoice->id]])
        ->assertForbidden();
});

test('marking invoices paid records a payment for what is still owed and credits commission', function () {
    Carbon::setTestNow('2026-11-20 09:30:00');
    $sales = Sales::factory()->create();
    SalesCommissionRule::create(['sales_id' => $sales->id, 'type' => 'self', 'first_join_amount' => 0, 'monthly_amount' => 10000]);

    $unpaid = listInvoice(listClient('Ani', $sales), 11);
    $partly = listInvoice(listClient('Budi', $sales), 11);
    Payment::create(['invoice_id' => $partly->id, 'method' => 'cash', 'amount' => 30000, 'paid_at' => now()]);

    $this->withSession(['auth.password_confirmed_at' => time()])
        ->patch(route('billing.invoices.bulk-mark-paid'), [
            'invoice_ids' => [$unpaid->id, $partly->id],
            'method' => 'transfer',
            'paid_at' => '2026-11-18',
            'reference' => 'BCA',
        ])
        ->assertRedirect()
        ->assertInertiaFlash('toast.type', 'success');

    // Rp100.000 for the untouched bill, the remaining Rp70.000 for the other.
    $payment = Payment::where('invoice_id', $unpaid->id)->sole();
    expect($payment->amount)->toBe(100000.0)
        ->and($payment->method)->toBe('transfer')
        ->and($payment->collector_id)->toBeNull()
        ->and($payment->reference)->toBe('BCA')
        ->and($payment->paid_at->toDateString())->toBe('2026-11-18')
        ->and(Payment::where('invoice_id', $partly->id)->latest('id')->first()->amount)->toBe(70000.0)
        ->and($unpaid->fresh()->status)->toBe('paid')
        ->and($unpaid->fresh()->paid_at->toDateString())->toBe('2026-11-18')
        ->and($partly->fresh()->status)->toBe('paid')
        ->and(Commission::where('invoice_id', $unpaid->id)->sole()->created_at->toDateString())->toBe('2026-11-18')
        ->and(Commission::where('type', 'monthly')->count())->toBe(2);
});

test('cash marked paid counts as cash held by whoever marked it', function () {
    $admin = User::factory()->create(['roles' => ['admin']]);
    $this->actingAs($admin);
    $invoice = listInvoice(listClient('Ani'), 11);

    $this->withSession(['auth.password_confirmed_at' => time()])
        ->patch(route('billing.invoices.bulk-mark-paid'), [
            'invoice_ids' => [$invoice->id],
            'method' => 'cash',
            'paid_at' => now()->toDateString(),
        ])
        ->assertSessionHasNoErrors();

    expect(Payment::undepositedCash()->where('collector_id', $admin->id)->sum('amount'))->toEqual(100000);
});

test('marking paid skips invoices already paid, waiting on midtrans or billed at Rp0', function () {
    $ok = listInvoice(listClient('Ani'), 11);
    $paid = listInvoice(listClient('Budi'), 11, 'paid');
    $pending = listInvoice(listClient('Citra'), 11, 'pending');
    $free = listInvoice(listClient('Dedi'), 11, amount: 0);

    $this->withSession(['auth.password_confirmed_at' => time()])
        ->patch(route('billing.invoices.bulk-mark-paid'), [
            'invoice_ids' => [$ok->id, $paid->id, $pending->id, $free->id],
            'method' => 'cash',
            'paid_at' => now()->toDateString(),
        ])
        ->assertInertiaFlash('toast.type', 'warning');

    expect($ok->fresh()->status)->toBe('paid')
        ->and($pending->fresh()->status)->toBe('pending')
        ->and($free->fresh()->status)->toBe('unpaid')
        ->and(Payment::whereIn('invoice_id', [$paid->id, $pending->id, $free->id])->exists())->toBeFalse();
});

test('a payment date in the future is refused', function () {
    $invoice = listInvoice(listClient('Ani'), 11);

    $this->withSession(['auth.password_confirmed_at' => time()])
        ->patch(route('billing.invoices.bulk-mark-paid'), [
            'invoice_ids' => [$invoice->id],
            'method' => 'cash',
            'paid_at' => now()->addDay()->toDateString(),
        ])
        ->assertSessionHasErrors('paid_at');

    expect($invoice->fresh()->status)->toBe('unpaid');
});

test('marking paid needs its own permission', function () {
    $invoice = listInvoice(listClient('Ani'), 11);
    $this->actingAs(User::factory()->create(['roles' => ['collector']]));

    $this->withSession(['auth.password_confirmed_at' => time()])
        ->patch(route('billing.invoices.bulk-mark-paid'), [
            'invoice_ids' => [$invoice->id],
            'method' => 'cash',
            'paid_at' => now()->toDateString(),
        ])
        ->assertForbidden();
});

test('the "all rows" page size shows every invoice on one page, and an unknown size falls back to the default', function () {
    foreach (range(1, 30) as $index) {
        listInvoice(listClient("Client {$index}"), 11);
    }

    $this->get(route('billing.invoices', ['per_page' => 1000]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('filters.per_page', 1000)
            ->where('invoices.per_page', 1000)
            ->where('invoices.last_page', 1)
            ->has('invoices.data', 30));

    $this->get(route('billing.invoices', ['per_page' => 999]))
        ->assertInertia(fn (Assert $page) => $page->where('invoices.per_page', 25));
});
