<?php

use App\Models\Client;
use App\Models\CollectorList;
use App\Models\Package;
use App\Models\Sales;
use App\Models\User;

function collectorListTestClient(Sales $sales, array $overrides = []): Client
{
    $package = Package::firstOrCreate(
        ['name' => 'Paket Test'],
        ['price' => 100000, 'is_active' => true],
    );

    return Client::create(array_merge([
        'sales_id' => $sales->id,
        'package_id' => $package->id,
        'name' => 'Client Test '.uniqid(),
        'status' => 'active',
        'billing_due_day' => 15,
        'joined_at' => now(),
    ], $overrides));
}

test('an admin can create a collector list', function () {
    $collector = User::factory()->create(['roles' => ['collector']]);

    $this->actingAs(User::factory()->create(['roles' => ['admin']]))
        ->post(route('billing.collector-lists.store'), [
            'name' => 'List Barat',
            'collector_id' => $collector->id,
        ])
        ->assertRedirect();

    $list = CollectorList::sole();

    expect($list->name)->toBe('List Barat')
        ->and($list->collector_id)->toBe($collector->id);
});

test('a collector list can be created without a collector assigned yet', function () {
    $this->actingAs(User::factory()->create(['roles' => ['admin']]))
        ->post(route('billing.collector-lists.store'), ['name' => 'List Belum Ditugaskan'])
        ->assertRedirect();

    expect(CollectorList::sole()->collector_id)->toBeNull();
});

test('only users with the collector role can be picked as the collector', function () {
    $salesOnly = User::factory()->create(['roles' => ['sales']]);

    $this->actingAs(User::factory()->create(['roles' => ['admin']]))
        ->post(route('billing.collector-lists.store'), [
            'name' => 'List Barat',
            'collector_id' => $salesOnly->id,
        ])
        ->assertInvalid(['collector_id']);

    expect(CollectorList::count())->toBe(0);
});

test('the collector dropdown lists collectors, plus whoever already holds a list', function () {
    $collector = User::factory()->create(['name' => 'Aktif', 'roles' => ['collector']]);
    $formerCollector = User::factory()->create(['name' => 'Mantan', 'roles' => ['sales']]);
    User::factory()->create(['name' => 'Sales Saja', 'roles' => ['sales']]);
    CollectorList::create(['name' => 'List Lama', 'collector_id' => $formerCollector->id]);

    $this->actingAs(User::factory()->create(['roles' => ['admin']]))
        ->get(route('billing.collector-lists.index'))
        ->assertInertia(fn ($page) => $page
            ->has('collectorOptions', 2)
            ->where('collectorOptions.0.name', 'Aktif')
            ->where('collectorOptions.1.name', 'Mantan'));
});

test('a list keeps its current collector on save even after that role was removed', function () {
    $formerCollector = User::factory()->create(['roles' => ['sales']]);
    $list = CollectorList::create(['name' => 'List Lama', 'collector_id' => $formerCollector->id]);

    $this->actingAs(User::factory()->create(['roles' => ['admin']]))
        ->put(route('billing.collector-lists.update', $list), [
            'name' => 'List Baru',
            'collector_id' => $formerCollector->id,
        ])
        ->assertValid();

    expect($list->fresh()->name)->toBe('List Baru');

    $salesOnly = User::factory()->create(['roles' => ['sales']]);

    $this->actingAs(User::factory()->create(['roles' => ['admin']]))
        ->put(route('billing.collector-lists.update', $list), [
            'name' => 'List Baru',
            'collector_id' => $salesOnly->id,
        ])
        ->assertInvalid(['collector_id']);
});

test('a non-admin cannot create a collector list', function () {
    $this->actingAs(User::factory()->create(['roles' => ['sales']]))
        ->post(route('billing.collector-lists.store'), ['name' => 'List Barat'])
        ->assertForbidden();

    expect(CollectorList::count())->toBe(0);
});

test('guests cannot access collector lists', function () {
    $this->get(route('billing.collector-lists.index'))
        ->assertRedirect(route('login'));
});

test('an admin can rename a list and reassign it to a different collector', function () {
    $oldCollector = User::factory()->create(['roles' => ['collector']]);
    $newCollector = User::factory()->create(['roles' => ['collector']]);
    $list = CollectorList::create(['name' => 'List Lama', 'collector_id' => $oldCollector->id]);

    $this->actingAs(User::factory()->create(['roles' => ['admin']]))
        ->put(route('billing.collector-lists.update', $list), [
            'name' => 'List Baru',
            'collector_id' => $newCollector->id,
        ])
        ->assertRedirect();

    $list->refresh();

    expect($list->name)->toBe('List Baru')
        ->and($list->collector_id)->toBe($newCollector->id);
});

test('deleting a list unassigns its clients instead of deleting them', function () {
    $sales = Sales::factory()->create();
    $list = CollectorList::create(['name' => 'List Barat']);
    $client = collectorListTestClient($sales, ['collector_list_id' => $list->id]);

    $this->actingAs(User::factory()->create(['roles' => ['admin']]))
        ->delete(route('billing.collector-lists.destroy', $list))
        ->assertRedirect();

    expect(CollectorList::find($list->id))->toBeNull()
        ->and($client->fresh()->collector_list_id)->toBeNull();
});

test('an admin can add every client of a sales to a list in one go', function () {
    $sales = Sales::factory()->create();
    $otherSales = Sales::factory()->create();
    $list = CollectorList::create(['name' => 'List Barat']);

    $clientOne = collectorListTestClient($sales);
    $clientTwo = collectorListTestClient($sales);
    $unrelatedClient = collectorListTestClient($otherSales);

    $this->actingAs(User::factory()->create(['roles' => ['admin']]))
        ->post(route('billing.collector-lists.clients.sync', $list), ['sales_id' => $sales->id])
        ->assertRedirect();

    expect($clientOne->fresh()->collector_list_id)->toBe($list->id)
        ->and($clientTwo->fresh()->collector_list_id)->toBe($list->id)
        ->and($unrelatedClient->fresh()->collector_list_id)->toBeNull();
});

test('an admin can add a hand-picked set of clients to a list', function () {
    $sales = Sales::factory()->create();
    $list = CollectorList::create(['name' => 'List Barat']);
    $client = collectorListTestClient($sales);

    $this->actingAs(User::factory()->create(['roles' => ['admin']]))
        ->post(route('billing.collector-lists.clients.sync', $list), ['client_ids' => [$client->id]])
        ->assertRedirect();

    expect($client->fresh()->collector_list_id)->toBe($list->id);
});

test('a client already in another list is not moved by adding it to a new list', function () {
    $sales = Sales::factory()->create();
    $oldList = CollectorList::create(['name' => 'List Lama']);
    $newList = CollectorList::create(['name' => 'List Baru']);
    $assigned = collectorListTestClient($sales, ['collector_list_id' => $oldList->id]);
    $free = collectorListTestClient($sales);

    $this->actingAs(User::factory()->create(['roles' => ['admin']]))
        ->post(route('billing.collector-lists.clients.sync', $newList), ['client_ids' => [$assigned->id, $free->id]])
        ->assertRedirect();

    expect($assigned->fresh()->collector_list_id)->toBe($oldList->id)
        ->and($free->fresh()->collector_list_id)->toBe($newList->id);
});

test('adding every client of a sales skips those already in another list', function () {
    $sales = Sales::factory()->create();
    $oldList = CollectorList::create(['name' => 'List Lama']);
    $newList = CollectorList::create(['name' => 'List Baru']);
    $assigned = collectorListTestClient($sales, ['collector_list_id' => $oldList->id]);
    $free = collectorListTestClient($sales);

    $this->actingAs(User::factory()->create(['roles' => ['admin']]))
        ->post(route('billing.collector-lists.clients.sync', $newList), ['sales_id' => $sales->id])
        ->assertRedirect();

    expect($assigned->fresh()->collector_list_id)->toBe($oldList->id)
        ->and($free->fresh()->collector_list_id)->toBe($newList->id);
});

test('a client can be added to a new list after being removed from its old one', function () {
    $sales = Sales::factory()->create();
    $oldList = CollectorList::create(['name' => 'List Lama']);
    $newList = CollectorList::create(['name' => 'List Baru']);
    $client = collectorListTestClient($sales, ['collector_list_id' => $oldList->id]);
    $admin = User::factory()->create(['roles' => ['admin']]);

    $this->actingAs($admin)
        ->delete(route('billing.collector-lists.clients.remove', [$oldList, $client]))
        ->assertRedirect();
    $this->actingAs($admin)
        ->post(route('billing.collector-lists.clients.sync', $newList), ['client_ids' => [$client->id]])
        ->assertRedirect();

    expect($client->fresh()->collector_list_id)->toBe($newList->id);
});

test('syncing clients requires either a sales id or a list of client ids', function () {
    $list = CollectorList::create(['name' => 'List Barat']);

    $this->actingAs(User::factory()->create(['roles' => ['admin']]))
        ->post(route('billing.collector-lists.clients.sync', $list), [])
        ->assertInvalid(['sales_id']);
});

test('an admin can remove a single client from a list', function () {
    $sales = Sales::factory()->create();
    $list = CollectorList::create(['name' => 'List Barat']);
    $client = collectorListTestClient($sales, ['collector_list_id' => $list->id]);

    $this->actingAs(User::factory()->create(['roles' => ['admin']]))
        ->delete(route('billing.collector-lists.clients.remove', [$list, $client]))
        ->assertRedirect();

    expect($client->fresh()->collector_list_id)->toBeNull();
});

test('removing a client from a list it does not belong to fails', function () {
    $sales = Sales::factory()->create();
    $list = CollectorList::create(['name' => 'List Barat']);
    $otherList = CollectorList::create(['name' => 'List Lain']);
    $client = collectorListTestClient($sales, ['collector_list_id' => $otherList->id]);

    $this->actingAs(User::factory()->create(['roles' => ['admin']]))
        ->delete(route('billing.collector-lists.clients.remove', [$list, $client]))
        ->assertNotFound();

    expect($client->fresh()->collector_list_id)->toBe($otherList->id);
});
