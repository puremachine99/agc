<?php

use App\Models\Client;
use App\Models\CollectionAttempt;
use App\Models\CollectorList;
use App\Models\Invoice;
use App\Models\Package;
use App\Models\Sales;
use App\Models\User;
use App\Notifications\InvoiceDueSoonDigest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    // The page is new: not in the built Vite manifest until the next build.
    $this->withoutVite();
    $this->travelTo(Carbon::create(2026, 11, 15, 9));
    $this->collector = User::factory()->create(['roles' => ['collector']]);
    $this->list = CollectorList::create(['name' => 'Rute A', 'collector_id' => $this->collector->id]);
});

function scheduledBill(CollectorList $list, string $dueDate, string $status = 'unpaid', string $name = 'Ani'): Invoice
{
    $client = Client::create([
        'sales_id' => Sales::factory()->create()->id,
        'package_id' => Package::firstOrCreate(['name' => 'Paket Jadwal'], ['price' => 100000, 'is_active' => true])->id,
        'collector_list_id' => $list->id,
        'name' => $name,
        'status' => 'active',
        'joined_at' => '2026-01-'.substr($dueDate, 8, 2),
    ]);

    $due = Carbon::parse($dueDate);

    return Invoice::create([
        'client_id' => $client->id,
        'period_month' => $due->month,
        'period_year' => $due->year,
        'amount' => 100000,
        'status' => $status,
        'due_date' => $dueDate,
        'paid_at' => $status === 'paid' ? now() : null,
    ]);
}

test('the calendar gets per-day totals, the cards per-bucket totals, and the list the bills to collect', function () {
    $late = scheduledBill($this->list, '2026-10-20', name: 'Telat Oktober');
    $today = scheduledBill($this->list, '2026-11-15', name: 'Hari Ini');
    $soon = scheduledBill($this->list, '2026-11-18', name: 'Tiga Hari Lagi');
    scheduledBill($this->list, '2026-11-28', name: 'Akhir Bulan');
    scheduledBill($this->list, '2026-11-28', name: 'Akhir Bulan Juga');
    scheduledBill($this->list, '2026-11-05', 'paid', 'Sudah Lunas');
    scheduledBill($this->list, '2026-12-20', name: 'Desember');

    $this->actingAs($this->collector)
        ->get(route('collector.schedule'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('collector/Schedule')
            ->where('month', '2026-11')
            ->where('today', '2026-11-15')
            ->where('soonDays', 3)
            ->where('calendar', fn ($days) => collect($days)->keyBy('date')->map(fn ($day) => [$day['open_count'], $day['paid_count']])->sortKeys()->all() === [
                '2026-11-05' => [0, 1],
                '2026-11-15' => [1, 0],
                '2026-11-18' => [1, 0],
                '2026-11-28' => [2, 0],
            ])
            ->where('summary.late', ['count' => 1, 'total' => 100000])
            ->where('summary.today', ['count' => 1, 'total' => 100000])
            ->where('summary.soon', ['count' => 1, 'total' => 100000])
            // The agenda: unpaid up to 3 days ahead, earliest first.
            ->where('bills.total', 3)
            ->where('bills.data.0.id', $late->id)
            ->where('bills.data.1.id', $today->id)
            ->where('bills.data.2.id', $soon->id)
            ->where('bills.data.0.collection_date', '2026-10-20')
            // The client's history is fetched when a dialog opens, not per row.
            ->missing('bills.data.0.client.invoices')
            ->has('bills.data.0.client.package')
            ->has('bills.data.0.collection_attempts'));
});

test('picking a day lists that day, unpaid first, and the list is paginated and searchable', function () {
    scheduledBill($this->list, '2026-11-28', 'paid', 'Ani Lunas');
    foreach (range(1, 16) as $number) {
        scheduledBill($this->list, '2026-11-28', name: sprintf('Budi %02d', $number));
    }

    $this->actingAs($this->collector)
        ->get(route('collector.schedule', ['date' => '2026-11-28']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('filters.date', '2026-11-28')
            ->where('bills.total', 17)
            ->has('bills.data', 15)
            ->where('bills.data.0.client.name', 'Budi 01'));

    $this->get(route('collector.schedule', ['date' => '2026-11-28', 'page' => 2]))
        ->assertInertia(fn (Assert $page) => $page
            ->has('bills.data', 2)
            ->where('bills.data.1.client.name', 'Ani Lunas'));

    $this->get(route('collector.schedule', ['date' => '2026-11-28', 'search' => 'budi 07']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('filters.search', 'budi 07')
            ->where('bills.total', 1)
            ->where('bills.data.0.client.name', 'Budi 07'));
});

test('another month can be opened, and a collector only sees their own lists', function () {
    scheduledBill($this->list, '2026-12-20', name: 'Desember');
    $otherList = CollectorList::create(['name' => 'Rute B', 'collector_id' => User::factory()->create(['roles' => ['collector']])->id]);
    scheduledBill($otherList, '2026-12-21', name: 'Milik Orang Lain');

    $this->actingAs($this->collector)
        ->get(route('collector.schedule', ['month' => '2026-12', 'date' => '2026-12-21']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('month', '2026-12')
            ->where('calendar', [['date' => '2026-12-20', 'open_count' => 1, 'open_total' => 100000, 'paid_count' => 0]])
            ->where('bills.total', 0)
            ->where('seesAllLists', false)
            ->where('collectorOptions', []));
});

test('someone seeing every list can narrow the schedule to one collector', function () {
    scheduledBill($this->list, '2026-11-16', name: 'Rute A');
    $other = User::factory()->create(['roles' => ['collector']]);
    scheduledBill(CollectorList::create(['name' => 'Rute B', 'collector_id' => $other->id]), '2026-11-17', name: 'Rute B');

    $this->actingAs(User::factory()->create(['roles' => ['admin']]))
        ->get(route('collector.schedule'))
        ->assertInertia(fn (Assert $page) => $page->where('bills.total', 2)->has('collectorOptions', 2));

    $this->get(route('collector.schedule', ['collector' => $other->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('bills.total', 1)
            ->where('bills.data.0.client.name', 'Rute B')
            ->where('selectedCollector', $other->id));
});

test('a failed visit is recorded with its reason and moves the bill to the agreed day', function () {
    $bill = scheduledBill($this->list, '2026-11-14');

    $this->actingAs($this->collector)
        ->from(route('collector.schedule'))
        ->post(route('billing.invoices.collection-attempts.store', $bill), [
            'note' => 'Belum gajian, minta ditagih tanggal 5',
            'next_visit_on' => '2026-12-05',
        ])
        ->assertRedirect(route('collector.schedule'))
        ->assertSessionHasNoErrors();

    $attempt = CollectionAttempt::sole();

    expect($attempt->invoice_id)->toBe($bill->id)
        ->and($attempt->collector_id)->toBe($this->collector->id)
        ->and($attempt->note)->toBe('Belum gajian, minta ditagih tanggal 5')
        ->and($attempt->next_visit_on->toDateString())->toBe('2026-12-05')
        ->and($bill->fresh()->collect_on->toDateString())->toBe('2026-12-05')
        // How late it is still counts from the due date.
        ->and($bill->fresh()->due_date->toDateString())->toBe('2026-11-14');

    // No longer late this month: it waits for 5 December.
    $this->get(route('collector.schedule'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('bills.total', 0)
            ->where('summary.late.count', 0)
            ->where('calendar', []));

    $this->get(route('collector.schedule', ['month' => '2026-12', 'date' => '2026-12-05']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('calendar.0.date', '2026-12-05')
            ->where('bills.total', 1)
            ->where('bills.data.0.collection_date', '2026-12-05')
            ->where('bills.data.0.collection_attempts.0.note', 'Belum gajian, minta ditagih tanggal 5')
            ->where('bills.data.0.collection_attempts.0.collector.name', $this->collector->name));

    // And off the "perlu ditagih" list until then.
    $this->get(route('collector.index'))
        ->assertInertia(fn (Assert $page) => $page->has('invoices.data', 0));
});

test('a failed visit needs a reason and a day after today, at most 3 months ahead', function (array $input, string $field) {
    $bill = scheduledBill($this->list, '2026-11-14');

    $this->actingAs($this->collector)
        ->post(route('billing.invoices.collection-attempts.store', $bill), $input)
        ->assertSessionHasErrors($field);

    expect(CollectionAttempt::count())->toBe(0)
        ->and($bill->fresh()->collect_on)->toBeNull();
})->with([
    'no reason' => [['note' => '', 'next_visit_on' => '2026-11-18'], 'note'],
    'today' => [['note' => 'Tutup', 'next_visit_on' => '2026-11-15'], 'next_visit_on'],
    'too far' => [['note' => 'Tutup', 'next_visit_on' => '2027-03-01'], 'next_visit_on'],
    'not a date' => [['note' => 'Tutup', 'next_visit_on' => 'besok'], 'next_visit_on'],
]);

test('a collector cannot reschedule a bill of another list, nor a paid one', function () {
    $otherList = CollectorList::create(['name' => 'Rute B', 'collector_id' => User::factory()->create(['roles' => ['collector']])->id]);
    $notMine = scheduledBill($otherList, '2026-11-14', name: 'Bukan Saya');
    $paid = scheduledBill($this->list, '2026-11-14', 'paid', 'Lunas');
    $input = ['note' => 'Tutup', 'next_visit_on' => '2026-11-18'];

    $this->actingAs($this->collector)
        ->post(route('billing.invoices.collection-attempts.store', $notMine), $input)
        ->assertForbidden();

    $this->post(route('billing.invoices.collection-attempts.store', $paid), $input)
        ->assertSessionHasErrors('note');

    expect(CollectionAttempt::count())->toBe(0);
});

test('the daily digest follows the collection date and links to the schedule', function () {
    Notification::fake();
    scheduledBill($this->list, '2026-11-17', name: 'Dua Hari Lagi');
    scheduledBill($this->list, '2026-11-10', name: 'Dijadwal Ulang')->update(['collect_on' => '2026-11-25']);
    scheduledBill($this->list, '2026-11-25', name: 'Nanti');

    $this->artisan('billing:notify-due-invoices')->assertSuccessful();

    Notification::assertSentTo($this->collector, InvoiceDueSoonDigest::class, function (InvoiceDueSoonDigest $digest) {
        $data = $digest->toDatabase($this->collector);

        return str_starts_with($data['message'], '1 tagihan')
            && $data['url'] === route('collector.schedule');
    });
});

test('someone without access to the collector page cannot open the schedule', function () {
    $this->actingAs(User::factory()->create(['roles' => []]))
        ->get(route('collector.schedule'))
        ->assertForbidden();
});
