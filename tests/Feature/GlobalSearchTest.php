<?php

use App\Models\Client;
use App\Models\Odp;
use App\Models\Package;
use App\Models\Sales;
use App\Models\User;

function searchClient(array $attributes = []): Client
{
    $package = Package::create(['name' => 'Paket 20 Mbps', 'price' => 150000, 'is_active' => true]);

    return Client::create(array_merge([
        'sales_id' => Sales::factory()->create()->id,
        'package_id' => $package->id,
        'name' => 'Dinda',
        'phone' => '087822375305',
        'village' => 'Bendowulung',
        'status' => 'active',
        'billing_due_day' => 15,
        'joined_at' => now(),
    ], $attributes));
}

function globalSearchAdmin(): User
{
    return User::factory()->create(['roles' => ['admin']]);
}

test('guests cannot search', function () {
    $this->getJson(route('search.index', ['q' => 'din']))->assertUnauthorized();
});

test('an admin finds clients by name, phone or exact id, with their package and status', function () {
    $dinda = searchClient();
    searchClient(['name' => 'Budi', 'phone' => '0811']);

    $this->actingAs(globalSearchAdmin())
        ->getJson(route('search.index', ['q' => 'din']))
        ->assertOk()
        ->assertJsonCount(1, 'results')
        ->assertJsonPath('results.0.kind', 'client')
        ->assertJsonPath('results.0.id', $dinda->id)
        ->assertJsonPath('results.0.title', 'Dinda')
        ->assertJsonPath('results.0.badge', 'Aktif')
        ->assertJsonPath('results.0.url', null)
        ->assertJsonPath('results.0.subtitle', "#{$dinda->id} · Bendowulung · Paket 20 Mbps · 087822375305");

    $this->actingAs(globalSearchAdmin())
        ->getJson(route('search.index', ['q' => '375305']))
        ->assertJsonPath('results.0.title', 'Dinda');

    $this->actingAs(globalSearchAdmin())
        ->getJson(route('search.index', ['q' => (string) $dinda->id]))
        ->assertJsonPath('results.0.id', $dinda->id);
});

test('staff, sales, network nodes and packages are found too', function () {
    User::factory()->create(['name' => 'Husna Kolektor', 'roles' => ['collector']]);
    Sales::factory()->create(['name' => 'Husna Sales']);
    Odp::factory()->create(['code' => 'ODP-HUS-01', 'name' => 'ODP Husna']);

    $kinds = collect(
        $this->actingAs(globalSearchAdmin())
            ->getJson(route('search.index', ['q' => 'husna']))
            ->assertOk()
            ->json('results'),
    )->pluck('kind');

    expect($kinds->all())->toContain('user', 'sales', 'odp');

    $this->actingAs(globalSearchAdmin())
        ->getJson(route('search.index', ['q' => 'ODP-HUS']))
        ->assertJsonPath('results.0.kind', 'odp')
        ->assertJsonPath('results.0.title', 'ODP-HUS-01 — ODP Husna')
        ->assertJsonPath('results.0.url', route('network.odps.index', ['search' => 'ODP-HUS-01'], false));
});

test('a one-letter query returns nothing', function () {
    searchClient();

    $this->actingAs(globalSearchAdmin())
        ->getJson(route('search.index', ['q' => 'd']))
        ->assertJsonCount(0, 'results');
});

test('results are limited to what the user may open', function () {
    $ownUser = User::factory()->create(['roles' => ['sales']]);
    $ownSales = Sales::factory()->create(['user_id' => $ownUser->id, 'name' => 'Sales Dinda']);

    $own = searchClient(['sales_id' => $ownSales->id, 'name' => 'Dinda Milik Sendiri']);
    searchClient(['name' => 'Dinda Orang Lain']);
    User::factory()->create(['name' => 'Dinda Staff']);

    $results = collect(
        $this->actingAs($ownUser)
            ->getJson(route('search.index', ['q' => 'dinda']))
            ->assertOk()
            ->json('results'),
    );

    // Only their own client, opened on their own client list; no staff.
    expect($results->pluck('title')->all())->toBe(['Dinda Milik Sendiri'])
        ->and($results->first()['url'])->toBe(route('sales.clients.index', ['search' => $own->name], false));
});

test('the client detail opened from search needs the client list permission', function () {
    $client = searchClient();

    $this->actingAs(globalSearchAdmin())
        ->getJson(route('search.client', $client))
        ->assertOk()
        ->assertJsonPath('client.name', 'Dinda')
        ->assertJsonPath('client.package.name', 'Paket 20 Mbps')
        ->assertJsonMissingPath('client.password');

    $this->actingAs(User::factory()->create(['roles' => ['sales']]))
        ->getJson(route('search.client', $client))
        ->assertForbidden();
});
