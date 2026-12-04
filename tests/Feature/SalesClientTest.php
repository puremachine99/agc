<?php

use App\Models\Client;
use App\Models\Invoice;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

function createSalesUser(): User
{
    $salesUser = User::factory()->create(['roles' => ['sales']]);

    DB::table('sales')->insert([
        'user_id' => $salesUser->id,
        'name' => $salesUser->name,
        'status' => 'active',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    return $salesUser;
}

function createSalesPackageId(): int
{
    return DB::table('packages')->insertGetId([
        'name' => 'Paket Test',
        'price' => 100000,
        'is_active' => true,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

test('guests cannot access the sales client page', function () {
    $this->get(route('sales.clients.index'))->assertRedirect(route('login'));
});

test('a non-sales, non-admin role cannot access the sales client page', function () {
    $this->actingAs(User::factory()->create(['roles' => ['teknisi']]))
        ->get(route('sales.clients.index'))
        ->assertForbidden();
});

test('a sales user with no linked sales profile just sees an empty list, not an error', function () {
    $this->actingAs(User::factory()->create(['roles' => ['sales']]))
        ->get(route('sales.clients.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('sales/Clients')
            ->has('clients.data', 0)
        );
});

test('a sales user only sees their own clients on the sales client page', function () {
    $salesUser = createSalesUser();
    $ownSalesId = DB::table('sales')->where('user_id', $salesUser->id)->value('id');
    $packageId = createSalesPackageId();

    DB::table('clients')->insert([
        'sales_id' => $ownSalesId,
        'package_id' => $packageId,
        'name' => 'Client Milik Sendiri',
        'status' => 'active',
        'joined_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    // Belongs to a different sales — should stay invisible.
    $otherSalesId = DB::table('sales')->insertGetId([
        'user_id' => User::factory()->create()->id,
        'name' => 'Sales Lain',
        'status' => 'active',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    DB::table('clients')->insert([
        'sales_id' => $otherSalesId,
        'package_id' => $packageId,
        'name' => 'Client Sales Lain',
        'status' => 'active',
        'joined_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->actingAs($salesUser)
        ->get(route('sales.clients.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('sales/Clients')
            ->has('clients.data', 1)
            ->where('clients.data.0.name', 'Client Milik Sendiri')
        );
});

test('a sales user creating a client is always assigned to their own sales profile', function () {
    $salesUser = createSalesUser();
    $ownSalesId = DB::table('sales')->where('user_id', $salesUser->id)->value('id');
    $packageId = createSalesPackageId();

    $this->actingAs($salesUser)
        ->post(route('sales.clients.store'), [
            'package_id' => $packageId,
            'name' => 'Client Baru',
            'joined_at' => now()->toDateString(),
        ])
        ->assertRedirect(route('sales.clients.index'));

    $this->assertDatabaseHas('clients', [
        'name' => 'Client Baru',
        'sales_id' => $ownSalesId,
        'status' => 'pending_installation',
    ]);
});

test('a sales user can save the full address picked from the region dropdowns', function () {
    $salesUser = createSalesUser();

    $this->actingAs($salesUser)
        ->post(route('sales.clients.store'), [
            'package_id' => createSalesPackageId(),
            'name' => 'Client Beralamat',
            'joined_at' => now()->toDateString(),
            'province' => 'Jawa Timur',
            'city' => 'Kabupaten Blitar',
            'district' => 'Sanankulon',
            'village' => 'Bendosari',
        ])
        ->assertRedirect(route('sales.clients.index'));

    $this->assertDatabaseHas('clients', [
        'name' => 'Client Beralamat',
        'province' => 'Jawa Timur',
        'city' => 'Kabupaten Blitar',
        'district' => 'Sanankulon',
        'village' => 'Bendosari',
    ]);
});

test('admins are notified to schedule a psb when a sales signs up a client', function () {
    $admin = User::factory()->create(['roles' => ['admin']]);
    $salesUser = createSalesUser();
    $packageId = createSalesPackageId();

    $this->actingAs($salesUser)
        ->post(route('sales.clients.store'), [
            'package_id' => $packageId,
            'name' => 'Client Pasang Baru',
            'joined_at' => now()->toDateString(),
        ])
        ->assertSessionHasNoErrors();

    $notification = $admin->notifications()->sole();

    expect($notification->data['title'])->toBe('Client Baru Perlu Dipasang')
        ->and($notification->data['url'])->toContain('type=psb');
});

test('the simplified sales form does not accept technical fields', function () {
    $salesUser = createSalesUser();
    $packageId = createSalesPackageId();

    $this->actingAs($salesUser)
        ->post(route('sales.clients.store'), [
            'package_id' => $packageId,
            'name' => 'Client Baru',
            'joined_at' => now()->toDateString(),
            'router_ip' => '10.0.0.5',
            'status' => 'suspended',
        ])
        ->assertRedirect(route('sales.clients.index'));

    $this->assertDatabaseHas('clients', [
        'name' => 'Client Baru',
        'router_ip' => null,
        'status' => 'pending_installation',
    ]);
});

test('uploading several client photos at once stores each on the server public disk', function () {
    Storage::fake('public');

    $salesUser = createSalesUser();
    $packageId = createSalesPackageId();

    $this->actingAs($salesUser)
        ->post(route('sales.clients.store'), [
            'package_id' => $packageId,
            'name' => 'Client Foto',
            'joined_at' => now()->toDateString(),
            'fotos' => [
                UploadedFile::fake()->image('client-1.jpg'),
                UploadedFile::fake()->image('client-2.jpg'),
            ],
        ])
        ->assertRedirect();

    $client = Client::where('name', 'Client Foto')->firstOrFail();

    expect($client->photos)->toHaveCount(2)
        ->and($client->photos->pluck('foto_link'))->each->not->toBeNull();
});

test('uploading more photos to an existing client adds to its photo list instead of replacing it', function () {
    Storage::fake('public');

    $salesUser = createSalesUser();
    $ownSalesId = DB::table('sales')->where('user_id', $salesUser->id)->value('id');
    $packageId = createSalesPackageId();

    $clientId = DB::table('clients')->insertGetId([
        'sales_id' => $ownSalesId,
        'package_id' => $packageId,
        'name' => 'Client Foto',
        'status' => 'active',
        'joined_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $client = Client::findOrFail($clientId);
    $client->photos()->create(['foto_link' => 'https://drive.example/existing.jpg']);

    $this->actingAs($salesUser)
        ->put(route('sales.clients.update', $client), [
            'package_id' => $packageId,
            'name' => 'Client Foto',
            'joined_at' => now()->toDateString(),
            'fotos' => [UploadedFile::fake()->image('client-new.jpg')],
        ])
        ->assertRedirect();

    expect($client->photos()->count())->toBe(2);
});

test('a sales user can delete one of their client photos', function () {
    $salesUser = createSalesUser();
    $ownSalesId = DB::table('sales')->where('user_id', $salesUser->id)->value('id');
    $packageId = createSalesPackageId();

    $clientId = DB::table('clients')->insertGetId([
        'sales_id' => $ownSalesId,
        'package_id' => $packageId,
        'name' => 'Client Foto',
        'status' => 'active',
        'joined_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $client = Client::findOrFail($clientId);
    $photo = $client->photos()->create(['foto_link' => 'https://drive.example/one.jpg']);

    $this->actingAs($salesUser)
        ->delete(route('sales.clients.photos.destroy', [$client, $photo]))
        ->assertRedirect();

    $this->assertDatabaseMissing('client_photos', ['id' => $photo->id]);
});

test('a sales user cannot delete a photo belonging to another sales client', function () {
    $salesUser = createSalesUser();
    $otherSalesId = DB::table('sales')->insertGetId([
        'user_id' => User::factory()->create()->id,
        'name' => 'Sales Lain',
        'status' => 'active',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $packageId = createSalesPackageId();

    $clientId = DB::table('clients')->insertGetId([
        'sales_id' => $otherSalesId,
        'package_id' => $packageId,
        'name' => 'Client Sales Lain',
        'status' => 'active',
        'joined_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $client = Client::findOrFail($clientId);
    $photo = $client->photos()->create(['foto_link' => 'https://drive.example/one.jpg']);

    $this->actingAs($salesUser)
        ->delete(route('sales.clients.photos.destroy', [$client, $photo]))
        ->assertForbidden();

    $this->assertDatabaseHas('client_photos', ['id' => $photo->id]);
});

test('a sales user cannot update a client belonging to another sales', function () {
    $salesUser = createSalesUser();
    $otherSalesId = DB::table('sales')->insertGetId([
        'user_id' => User::factory()->create()->id,
        'name' => 'Sales Lain',
        'status' => 'active',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $packageId = createSalesPackageId();

    $clientId = DB::table('clients')->insertGetId([
        'sales_id' => $otherSalesId,
        'package_id' => $packageId,
        'name' => 'Client Sales Lain',
        'status' => 'active',
        'joined_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $client = Client::findOrFail($clientId);

    $this->actingAs($salesUser)
        ->put(route('sales.clients.update', $client), [
            'package_id' => $packageId,
            'name' => 'Coba Ubah',
            'joined_at' => now()->toDateString(),
        ])
        ->assertForbidden();

    expect($client->fresh()->name)->not->toBe('Coba Ubah');
});

test('a sales user can update their own client', function () {
    $salesUser = createSalesUser();
    $ownSalesId = DB::table('sales')->where('user_id', $salesUser->id)->value('id');
    $packageId = createSalesPackageId();

    $clientId = DB::table('clients')->insertGetId([
        'sales_id' => $ownSalesId,
        'package_id' => $packageId,
        'name' => 'Client Lama',
        'status' => 'active',
        'joined_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $client = Client::findOrFail($clientId);

    $this->actingAs($salesUser)
        ->put(route('sales.clients.update', $client), [
            'package_id' => $packageId,
            'name' => 'Client Baru Nama',
            'joined_at' => $client->joined_at->toDateString(),
        ])
        ->assertRedirect(route('sales.clients.index'));

    expect($client->fresh()->name)->toBe('Client Baru Nama');
});

test('the sales client list is paginated, searchable and filterable on the server, scoped to their own clients', function () {
    $salesUser = createSalesUser();
    $ownSalesId = DB::table('sales')->where('user_id', $salesUser->id)->value('id');
    $packageId = createSalesPackageId();

    $otherSalesId = DB::table('sales')->insertGetId([
        'user_id' => User::factory()->create()->id, 'name' => 'Sales Lain', 'status' => 'active',
        'created_at' => now(), 'updated_at' => now(),
    ]);

    $make = fn (int $salesId, string $name, string $status = 'active') => Client::create([
        'sales_id' => $salesId, 'package_id' => $packageId, 'name' => $name, 'status' => $status, 'joined_at' => now(),
    ]);

    $make($ownSalesId, 'Citra');
    $make($ownSalesId, 'Ani', 'suspended');
    $make($ownSalesId, 'Budi');
    $make($otherSalesId, 'Ani Orang Lain');

    $total = fn (array $query) => $this->actingAs($salesUser)->get(route('sales.clients.index', $query))->viewData('page')['props']['clients']['total'];

    expect($total([]))->toBe(3)
        ->and($total(['status' => 'active']))->toBe(2)
        ->and($total(['search' => 'ani']))->toBe(1)
        ->and($total(['status' => 'bogus', 'per_page' => 9999]))->toBe(3);

    $this->actingAs($salesUser)
        ->get(route('sales.clients.index', ['sort' => 'name', 'direction' => 'desc']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('clients.data.0.name', 'Citra')
            ->where('stats', ['total' => 3, 'active' => 2, 'inactive' => 1])
            ->missing('clients.data.0.invoices'));

    foreach (['package', 'status', 'joined_at'] as $sort) {
        $this->actingAs($salesUser)->get(route('sales.clients.index', ['sort' => $sort]))->assertOk();
    }
});

test('a sales user can load the payment history of their own client but not of someone elses', function () {
    $salesUser = createSalesUser();
    $ownSalesId = DB::table('sales')->where('user_id', $salesUser->id)->value('id');
    $packageId = createSalesPackageId();

    $otherSalesId = DB::table('sales')->insertGetId([
        'user_id' => User::factory()->create()->id, 'name' => 'Sales Lain', 'status' => 'active',
        'created_at' => now(), 'updated_at' => now(),
    ]);

    $own = Client::create(['sales_id' => $ownSalesId, 'package_id' => $packageId, 'name' => 'Milik Saya', 'status' => 'active', 'joined_at' => now()]);
    $foreign = Client::create(['sales_id' => $otherSalesId, 'package_id' => $packageId, 'name' => 'Milik Lain', 'status' => 'active', 'joined_at' => now()]);

    $invoice = $own->invoices()->create(['period_month' => 7, 'period_year' => 2026, 'amount' => 100000, 'status' => 'paid', 'due_date' => now(), 'paid_at' => now()]);
    $invoice->payments()->create(['method' => 'cash', 'amount' => 100000, 'paid_at' => now()]);

    $this->actingAs($salesUser)
        ->getJson(route('sales.clients.show', $own))
        ->assertOk()
        ->assertJsonCount(1, 'invoices')
        ->assertJsonPath('invoices.0.payments.0.method', 'cash');

    $this->actingAs($salesUser)
        ->getJson(route('sales.clients.show', $foreign))
        ->assertForbidden();
});

test('a sales finds which of their clients paid, still owe, or were not billed for a month', function () {
    $this->travelTo(Carbon::create(2026, 11, 20));
    $salesUser = createSalesUser();
    $salesId = $salesUser->sales->id;
    $packageId = createSalesPackageId();

    $client = fn (string $name) => Client::create([
        'sales_id' => $salesId,
        'package_id' => $packageId,
        'name' => $name,
        'status' => 'active',
        'billing_due_day' => 10,
        'joined_at' => '2026-01-01',
    ]);
    $bill = fn (Client $client, int $month, string $status, int $amount = 100000) => Invoice::create([
        'client_id' => $client->id,
        'period_month' => $month,
        'period_year' => 2026,
        'amount' => $amount,
        'status' => $status,
        'due_date' => Carbon::create(2026, $month, 10),
        'paid_at' => $status === 'paid' ? now() : null,
    ]);

    $bill($client('Lunas'), 10, 'paid');
    $bill($client('Nunggak'), 10, 'unpaid');
    $bill($client('Gratis'), 10, 'unpaid', 0);
    $client('Belum Ditagih');
    $bill($client('Lunas November'), 11, 'paid');

    $names = fn (array $query) => collect(
        $this->actingAs($salesUser)->get(route('sales.clients.index', $query))->viewData('page')['props']['clients']['data'],
    )->pluck('name')->sort()->values()->all();

    expect($names(['period' => '2026-10', 'payment' => 'paid']))->toBe(['Lunas'])
        ->and($names(['period' => '2026-10', 'payment' => 'unpaid']))->toBe(['Nunggak'])
        ->and($names(['period' => '2026-10', 'payment' => 'unbilled']))->toBe(['Belum Ditagih', 'Lunas November'])
        // No period picked: this month.
        ->and($names(['payment' => 'paid']))->toBe(['Lunas November']);

    $this->actingAs($salesUser)
        ->get(route('sales.clients.index', ['period' => '2026-10', 'payment' => 'paid']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('filters.period', '2026-10')
            ->where('clients.data.0.invoices.0.status', 'paid')
            // Every month since the first install (January), up to now.
            ->where('periodOptions', ['2026-11', '2026-10', '2026-09', '2026-08', '2026-07', '2026-06', '2026-05', '2026-04', '2026-03', '2026-02', '2026-01']));
});

test('a billing period only lists clients already installed by then', function () {
    $this->travelTo(Carbon::create(2026, 11, 20));
    $salesUser = createSalesUser();
    $packageId = createSalesPackageId();

    foreach ([['Lama', '2025-12-16'], ['Akhir Januari', '2026-01-31'], ['Agustus', '2026-08-26']] as [$name, $joinedAt]) {
        Client::create(['sales_id' => $salesUser->sales->id, 'package_id' => $packageId, 'name' => $name, 'status' => 'active', 'billing_due_day' => 10, 'joined_at' => $joinedAt]);
    }

    $this->actingAs($salesUser)
        ->get(route('sales.clients.index', ['period' => '2026-01']))
        ->assertInertia(fn (Assert $page) => $page
            ->has('clients.data', 2)
            ->where('clients.data.0.name', 'Akhir Januari')
            ->where('clients.data.1.name', 'Lama')
            // The list of periods starts at the first install, December 2025.
            ->where('periodOptions', fn ($periods) => collect($periods)->last() === '2025-12' && collect($periods)->first() === '2026-11'));
});

test('a sales filters their clients by the month they were installed', function () {
    $salesUser = createSalesUser();
    $packageId = createSalesPackageId();

    foreach ([['Oktober', '2026-10-15'], ['November', '2026-11-03']] as [$name, $joinedAt]) {
        Client::create(['sales_id' => $salesUser->sales->id, 'package_id' => $packageId, 'name' => $name, 'status' => 'active', 'joined_at' => $joinedAt]);
    }

    $this->actingAs($salesUser)
        ->get(route('sales.clients.index', ['joined' => '2026-11']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('filters.joined', '2026-11')
            ->has('clients.data', 1)
            ->where('clients.data.0.name', 'November')
            ->where('joinedOptions', ['2026-11', '2026-10']));

    $this->actingAs($salesUser)
        ->get(route('sales.clients.index', ['joined' => 'bogus']))
        ->assertInertia(fn (Assert $page) => $page->where('filters.joined', null)->has('clients.data', 2));
});

test('each client shows the billing day and when the first bill falls, with the days since installation', function () {
    $this->travelTo(Carbon::create(2026, 11, 20));
    $salesUser = createSalesUser();
    $packageId = createSalesPackageId();

    foreach ([['Awal Desember', '2025-12-14'], ['Akhir Desember', '2025-12-27']] as [$name, $joinedAt]) {
        Client::create(['sales_id' => $salesUser->sales->id, 'package_id' => $packageId, 'name' => $name, 'status' => 'active', 'joined_at' => $joinedAt]);
    }

    // Postpaid on the day of installation: the first bill is the next
    // month, due on that same day.
    $this->actingAs($salesUser)
        ->get(route('sales.clients.index', ['sort' => 'joined_at', 'direction' => 'asc']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('clients.data.0.billing_schedule', [
                'due_day' => 14,
                'period' => '2026-01',
                'due_date' => '2026-01-14',
                'days_after_join' => 31,
            ])
            ->where('clients.data.1.billing_schedule', [
                'due_day' => 27,
                'period' => '2026-01',
                'due_date' => '2026-01-27',
                'days_after_join' => 31,
            ]));
});
