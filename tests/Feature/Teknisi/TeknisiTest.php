<?php

use App\Models\Client;
use App\Models\Package;
use App\Models\Sales;
use App\Models\Teknisi;
use App\Models\User;
use App\Models\WorkOrder;
use Inertia\Testing\AssertableInertia as Assert;

function createTeknisiForRosterTest(string $name = 'Teknisi Test', string $type = 'maintenance'): Teknisi
{
    return Teknisi::create([
        'user_id' => User::factory()->create(['roles' => ['teknisi']])->id,
        'name' => $name,
        'type' => $type,
    ]);
}

test('the teknisi roster lists teknisi with their work order counts', function () {
    $teknisi = createTeknisiForRosterTest();

    $package = Package::create(['name' => 'Paket Test', 'price' => 100000, 'is_active' => true]);
    $client = Client::create([
        'sales_id' => Sales::factory()->create()->id,
        'package_id' => $package->id,
        'name' => 'Client Test',
        'status' => 'active',
        'joined_at' => now(),
    ]);

    foreach (['pending', 'pending', 'in_progress', 'completed', 'cancelled'] as $status) {
        WorkOrder::create([
            'client_id' => $client->id,
            'teknisi_id' => $teknisi->id,
            'type' => 'maintenance',
            'status' => $status,
        ]);
    }

    $this->actingAs(User::factory()->create(['roles' => ['admin']]))
        ->get(route('teknisi.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('teknisi/Index')
            ->where('canManage', true)
            ->has('teknisi', 1)
            ->where('teknisi.0.name', 'Teknisi Test')
            ->where('teknisi.0.pending_count', 2)
            ->where('teknisi.0.in_progress_count', 1)
            ->where('teknisi.0.completed_count', 1),
        );
});

test('a teknisi can view the roster but cannot manage it', function () {
    $teknisi = createTeknisiForRosterTest();

    $this->actingAs($teknisi->user)
        ->get(route('teknisi.index'))
        ->assertInertia(fn (Assert $page) => $page->where('canManage', false));

    $this->actingAs($teknisi->user)
        ->put(route('teknisi.update', $teknisi), ['type' => 'psb'])
        ->assertForbidden();

    expect($teknisi->fresh()->type)->toBe('maintenance');
});

test('an admin can change a teknisi type', function () {
    $teknisi = createTeknisiForRosterTest();

    $this->actingAs(User::factory()->create(['roles' => ['admin']]))
        ->put(route('teknisi.update', $teknisi), ['type' => 'psb', 'employment' => 'freelance'])
        ->assertRedirect(route('teknisi.index'));

    expect($teknisi->fresh()->type)->toBe('psb')
        ->and($teknisi->fresh()->employment)->toBe('freelance');
});

test('an invalid teknisi type is rejected', function () {
    $teknisi = createTeknisiForRosterTest();

    $this->actingAs(User::factory()->create(['roles' => ['admin']]))
        ->put(route('teknisi.update', $teknisi), ['type' => 'lainnya'])
        ->assertSessionHasErrors('type');

    expect($teknisi->fresh()->type)->toBe('maintenance');
});
