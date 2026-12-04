<?php

use App\Models\Client;
use App\Models\Package;
use App\Models\Sales;
use App\Models\User;
use App\Rules\PackageAvailableToSales;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Inertia\Testing\AssertableInertia as Assert;

test('guests cannot access package index', function () {
    $this->get(route('packages.index'))->assertRedirect(route('login'));
});

test('package index renders with client count', function () {
    $packageId = DB::table('packages')->insertGetId([
        'name' => 'Paket Test',
        'description' => 'Deskripsi paket test',
        'price' => 100000,
        'is_active' => true,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $salesId = DB::table('sales')->insertGetId([
        'user_id' => User::factory()->create()->id,
        'name' => 'Sales Test',
        'status' => 'active',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    DB::table('clients')->insert([
        'sales_id' => $salesId,
        'package_id' => $packageId,
        'name' => 'Client Test',
        'status' => 'active',
        'joined_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->actingAs(User::factory()->create())
        ->get(route('packages.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('packages/Index')
            ->has('packages', 1)
            ->where('packages.0.name', 'Paket Test')
            ->where('packages.0.clients_count', 1),
        );
});

test('a sales user cannot change or delete a general package', function () {
    $package = Package::create(['name' => 'Paket Umum', 'price' => 100000, 'is_active' => true]);
    $sales = Sales::factory()->create();
    $sales->user->update(['roles' => ['sales']]);

    $this->actingAs($sales->user)
        ->put(route('packages.update', $package), [
            'name' => 'Paket Diubah Sales',
            'price' => 120000,
            'is_active' => true,
        ])
        ->assertForbidden();

    $this->actingAs($sales->user)
        ->delete(route('packages.destroy', $package))
        ->assertForbidden();

    $this->assertDatabaseHas('packages', ['id' => $package->id, 'name' => 'Paket Umum']);
});

test('a sales user manages their own pricelist and always owns what they create', function () {
    $sales = Sales::factory()->create();
    $sales->user->update(['roles' => ['sales']]);
    $otherSales = Sales::factory()->create();

    $this->actingAs($sales->user)
        ->post(route('packages.store'), [
            'sales_ids' => [$otherSales->id],
            'name' => 'Paket Budi',
            'speed_mbps' => 50,
            'price' => 110000,
            'is_active' => true,
        ])
        ->assertRedirect(route('packages.index'));

    $package = Package::query()->sole();

    expect($package->sales->modelKeys())->toBe([$sales->id])
        ->and($package->speed_mbps)->toBe(50);

    $this->actingAs($sales->user)
        ->put(route('packages.update', $package), [
            'name' => 'Paket Budi',
            'speed_mbps' => 50,
            'price' => 120000,
            'is_active' => false,
        ])
        ->assertRedirect(route('packages.index'));

    expect($package->fresh())
        ->price->toBe(120000.0)
        ->is_active->toBeFalse();
});

test('a sales user cannot touch another sales pricelist', function () {
    $sales = Sales::factory()->create();
    $sales->user->update(['roles' => ['sales']]);
    $otherPackage = Package::create(['name' => 'Paket Dodi', 'price' => 110000, 'is_active' => true]);
    $otherPackage->sales()->attach(Sales::factory()->create());

    $this->actingAs($sales->user)
        ->put(route('packages.update', $otherPackage), ['name' => 'X', 'price' => 1, 'is_active' => true])
        ->assertForbidden();

    $this->actingAs($sales->user)
        ->delete(route('packages.destroy', $otherPackage))
        ->assertForbidden();
});

test('a sales user only sees general packages and their own on the pricelist', function () {
    $sales = Sales::factory()->create();
    $sales->user->update(['roles' => ['sales']]);
    Package::create(['name' => 'Umum', 'price' => 100000, 'is_active' => true]);
    Package::create(['name' => 'Milik Sendiri', 'price' => 110000, 'is_active' => true])->sales()->attach($sales);
    Package::create(['name' => 'Milik Lain', 'price' => 110000, 'is_active' => true])->sales()->attach(Sales::factory()->create());

    $this->actingAs($sales->user)
        ->get(route('packages.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('packages/Index')
            ->has('packages', 2)
            ->where('packages.0.name', 'Milik Sendiri')
            ->where('packages.1.name', 'Umum')
            ->where('ownSalesId', $sales->id),
        );
});

test('admin can assign a package to a specific sales', function () {
    $sales = Sales::factory()->create();

    $this->actingAs(User::factory()->create())
        ->post(route('packages.store'), [
            'sales_ids' => [$sales->id],
            'name' => 'Paket Dodi',
            'speed_mbps' => 15,
            'price' => 110000,
            'is_active' => true,
        ])
        ->assertRedirect(route('packages.index'));

    expect(Package::query()->sole()->sales->modelKeys())->toBe([$sales->id]);
});

test('a client can only be given a package from its sales pricelist', function () {
    $sales = Sales::factory()->create();
    $otherPackage = Package::create(['name' => 'Paket Lain', 'price' => 110000, 'is_active' => true]);
    $otherPackage->sales()->attach(Sales::factory()->create());
    $ownPackage = Package::create(['name' => 'Paket Sendiri', 'price' => 110000, 'is_active' => true]);
    $ownPackage->sales()->attach($sales);

    $payload = [
        'sales_id' => $sales->id,
        'name' => 'Client Baru',
        'status' => 'active',
        'joined_at' => now()->toDateString(),
    ];

    $this->actingAs(User::factory()->create())
        ->post(route('clients.store'), [...$payload, 'package_id' => $otherPackage->id])
        ->assertSessionHasErrors('package_id');

    $this->actingAs(User::factory()->create())
        ->post(route('clients.store'), [...$payload, 'package_id' => $ownPackage->id])
        ->assertSessionHasNoErrors();
});

test('a package can be created', function () {
    $this->actingAs(User::factory()->create())
        ->post(route('packages.store'), [
            'name' => 'Paket Baru',
            'description' => 'Paket internet baru',
            'price' => 150000,
            'is_active' => true,
        ])
        ->assertRedirect(route('packages.index'));

    $this->assertDatabaseHas('packages', ['name' => 'Paket Baru', 'price' => 150000]);
});

test('a package requires a name and non-negative price', function () {
    $this->actingAs(User::factory()->create())
        ->post(route('packages.store'), [
            'price' => -1000,
            'is_active' => true,
        ])
        ->assertSessionHasErrors(['name', 'price']);
});

test('a package can be updated', function () {
    $packageId = DB::table('packages')->insertGetId([
        'name' => 'Paket Lama',
        'price' => 100000,
        'is_active' => true,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->actingAs(User::factory()->create())
        ->put(route('packages.update', $packageId), [
            'name' => 'Paket Diperbarui',
            'price' => 120000,
            'is_active' => false,
        ])
        ->assertRedirect(route('packages.index'));

    $this->assertDatabaseHas('packages', [
        'id' => $packageId,
        'name' => 'Paket Diperbarui',
        'price' => 120000,
        'is_active' => false,
    ]);
});

test('a package without clients can be deleted', function () {
    $packageId = DB::table('packages')->insertGetId([
        'name' => 'Paket Kosong',
        'price' => 100000,
        'is_active' => true,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->actingAs(User::factory()->create())
        ->delete(route('packages.destroy', $packageId))
        ->assertRedirect(route('packages.index'));

    $this->assertDatabaseMissing('packages', ['id' => $packageId]);
});

test('a package with clients cannot be deleted', function () {
    $packageId = DB::table('packages')->insertGetId([
        'name' => 'Paket Dipakai',
        'price' => 100000,
        'is_active' => true,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $salesId = DB::table('sales')->insertGetId([
        'user_id' => User::factory()->create()->id,
        'name' => 'Sales Test',
        'status' => 'active',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    DB::table('clients')->insert([
        'sales_id' => $salesId,
        'package_id' => $packageId,
        'name' => 'Client Test',
        'status' => 'active',
        'joined_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->actingAs(User::factory()->create())
        ->delete(route('packages.destroy', $packageId))
        ->assertRedirect(route('packages.index'));

    $this->assertDatabaseHas('packages', ['id' => $packageId]);
});

test('admin can share one package with several sales', function () {
    $budi = Sales::factory()->create();
    $titin = Sales::factory()->create();
    $dodi = Sales::factory()->create();

    $this->actingAs(User::factory()->create())
        ->post(route('packages.store'), [
            'sales_ids' => [$budi->id, $titin->id],
            'name' => 'Paket Bersama',
            'price' => 150000,
            'is_active' => true,
        ])
        ->assertRedirect(route('packages.index'));

    $package = Package::query()->sole();

    expect($package->sales->modelKeys())->toEqualCanonicalizing([$budi->id, $titin->id])
        ->and($package->isAvailableTo($budi))->toBeTrue()
        ->and($package->isAvailableTo($titin))->toBeTrue()
        ->and($package->isAvailableTo($dodi))->toBeFalse()
        ->and(Package::query()->availableTo($titin)->pluck('id')->all())->toBe([$package->id])
        ->and(Package::query()->availableTo($dodi)->count())->toBe(0);

    $this->actingAs(User::factory()->create())
        ->put(route('packages.update', $package), [
            'sales_ids' => [],
            'name' => 'Paket Bersama',
            'price' => 150000,
            'is_active' => true,
        ])
        ->assertRedirect(route('packages.index'));

    expect($package->fresh()->sales)->toBeEmpty()
        ->and($package->fresh()->isAvailableTo($dodi))->toBeTrue();
});

test('a sub-sales can sell a package shared with their upline', function () {
    $kepala = Sales::factory()->create();
    $anggota = Sales::factory()->create(['parent_sales_id' => $kepala->id]);
    $package = Package::create(['name' => 'Paket Tim', 'price' => 120000, 'is_active' => true]);
    $package->sales()->attach([$kepala->id, Sales::factory()->create()->id]);

    expect($package->fresh()->isAvailableTo($anggota))->toBeTrue()
        ->and(Package::query()->availableTo($anggota)->count())->toBe(1);
});

test('a sales user cannot change or delete a package shared with another sales', function () {
    $sales = Sales::factory()->create();
    $sales->user->update(['roles' => ['sales']]);
    $package = Package::create(['name' => 'Paket Bersama', 'price' => 150000, 'is_active' => true]);
    $package->sales()->attach([$sales->id, Sales::factory()->create()->id]);

    $this->actingAs($sales->user)
        ->get(route('packages.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->has('packages', 1)
            ->has('packages.0.sales', 2));

    $this->actingAs($sales->user)
        ->put(route('packages.update', $package), ['name' => 'X', 'price' => 1, 'is_active' => true])
        ->assertForbidden();

    $this->actingAs($sales->user)
        ->delete(route('packages.destroy', $package))
        ->assertForbidden();

    expect($package->fresh()->price)->toBe(150000.0);
});

test('a client keeps a package after its sales is removed from that package', function () {
    $sales = Sales::factory()->create();
    $package = Package::create(['name' => 'Paket Lama', 'price' => 110000, 'is_active' => true]);
    $package->sales()->attach([$sales->id, Sales::factory()->create()->id]);

    $this->actingAs(User::factory()->create())
        ->post(route('clients.store'), [
            'sales_id' => $sales->id,
            'package_id' => $package->id,
            'name' => 'Client Lama',
            'status' => 'active',
            'joined_at' => now()->toDateString(),
        ])
        ->assertSessionHasNoErrors();

    $package->sales()->detach($sales);

    $client = $package->clients()->sole();
    $passes = fn (int $packageId, ?Client $client) => Validator::make(
        ['package_id' => $packageId],
        ['package_id' => [new PackageAvailableToSales($sales, $client)]],
    )->passes();

    expect($client->package_id)->toBe($package->id)
        ->and($package->fresh()->isAvailableTo($sales))->toBeFalse()
        ->and($passes($package->id, $client))->toBeTrue()
        ->and($passes($package->id, null))->toBeFalse();
});

test('a sales user sees how many of their own clients use each package, an admin sees everyone\'s', function () {
    $sales = Sales::factory()->create();
    $sales->user->update(['roles' => ['sales']]);
    $other = Sales::factory()->create();
    $package = Package::create(['name' => 'Umum', 'price' => 100000, 'is_active' => true]);

    foreach ([$sales, $sales, $other] as $index => $owner) {
        Client::create([
            'sales_id' => $owner->id, 'package_id' => $package->id, 'name' => "Client {$index}",
            'status' => 'active', 'joined_at' => now(),
        ]);
    }

    $this->actingAs($sales->user)
        ->get(route('packages.index'))
        ->assertInertia(fn (Assert $page) => $page->where('packages.0.clients_count', 2));

    $this->actingAs(User::factory()->create(['roles' => ['admin']]))
        ->get(route('packages.index'))
        ->assertInertia(fn (Assert $page) => $page->where('packages.0.clients_count', 3));
});

test('the pricelist only offers active sales to give a package to', function () {
    Sales::factory()->create(['name' => 'Sales Aktif', 'status' => 'active']);
    Sales::factory()->create(['name' => 'Bukan Sales Lagi', 'status' => 'inactive']);

    $this->actingAs(User::factory()->create())
        ->get(route('packages.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->has('salesOptions', 1)
            ->where('salesOptions.0.name', 'Sales Aktif'));
});
