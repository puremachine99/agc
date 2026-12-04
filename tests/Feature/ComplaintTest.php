<?php

use App\Models\Client;
use App\Models\Complaint;
use App\Models\Package;
use App\Models\Sales;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

function createComplaintForNewClient(string $status = 'open'): Complaint
{
    $package = Package::create(['name' => 'Paket Test', 'price' => 100000, 'is_active' => true]);
    $sales = Sales::factory()->create();
    $client = Client::create([
        'sales_id' => $sales->id,
        'package_id' => $package->id,
        'name' => 'Client Test',
        'status' => 'active',
        'billing_due_day' => 15,
        'joined_at' => now(),
    ]);

    return Complaint::create([
        'client_id' => $client->id,
        'subject' => 'Internet lambat',
        'description' => 'Koneksi lambat sejak kemarin.',
        'status' => $status,
    ]);
}

test('guests cannot access the complaints list', function () {
    $this->get(route('complaints.index'))->assertRedirect(route('login'));
});

test('every role can view the complaints list', function () {
    createComplaintForNewClient();

    foreach (['admin', 'sales', 'teknisi', 'collector'] as $role) {
        $this->actingAs(User::factory()->create(['roles' => [$role]]))
            ->get(route('complaints.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('complaints/Index')
                ->has('complaints', 1)
                ->where('complaints.0.subject', 'Internet lambat')
                ->where('complaints.0.client.name', 'Client Test'),
            );
    }
});

test('only users with complaint permissions get the client options and action flags', function () {
    createComplaintForNewClient();

    $this->actingAs(User::factory()->create(['roles' => ['admin']]))
        ->get(route('complaints.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('canCreate', true)
            ->where('canUpdateStatus', true)
            ->has('clientOptions', 1),
        );

    $this->actingAs(User::factory()->create(['roles' => ['teknisi']]))
        ->get(route('complaints.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('canCreate', false)
            ->where('canUpdateStatus', false)
            ->has('clientOptions', 0),
        );
});

test('an admin can log a complaint on behalf of a client', function () {
    $existing = createComplaintForNewClient();

    $this->actingAs(User::factory()->create(['roles' => ['admin']]))
        ->post(route('complaints.store'), [
            'client_id' => $existing->client_id,
            'subject' => 'Modem mati',
            'description' => 'Dilaporkan via WA.',
        ])
        ->assertRedirect(route('complaints.index'));

    $complaint = Complaint::query()->where('subject', 'Modem mati')->firstOrFail();

    expect($complaint->client_id)->toBe($existing->client_id)
        ->and($complaint->status)->toBe('open');
});

test('an admin can update a complaint status', function () {
    $complaint = createComplaintForNewClient();

    $this->actingAs(User::factory()->create(['roles' => ['admin']]))
        ->patch(route('complaints.status.update', $complaint), ['status' => 'in_progress'])
        ->assertRedirect(route('complaints.index'));

    expect($complaint->fresh()->status)->toBe('in_progress');
});

test('an invalid complaint status is rejected', function () {
    $complaint = createComplaintForNewClient();

    $this->actingAs(User::factory()->create(['roles' => ['admin']]))
        ->patch(route('complaints.status.update', $complaint), ['status' => 'done'])
        ->assertSessionHasErrors('status');

    expect($complaint->fresh()->status)->toBe('open');
});

test('non-admin roles cannot log or update complaints', function () {
    $complaint = createComplaintForNewClient();
    $user = User::factory()->create(['roles' => ['teknisi']]);

    $this->actingAs($user)
        ->post(route('complaints.store'), [
            'client_id' => $complaint->client_id,
            'subject' => 'X',
            'description' => 'Y',
        ])
        ->assertForbidden();

    $this->actingAs($user)
        ->patch(route('complaints.status.update', $complaint), ['status' => 'closed'])
        ->assertForbidden();

    expect($complaint->fresh()->status)->toBe('open');
});
