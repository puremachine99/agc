<?php

use App\Models\Client;
use App\Models\Complaint;
use App\Models\Package;
use App\Models\Sales;
use Inertia\Testing\AssertableInertia as Assert;

function createPortalClientForComplaintTest(string $name = 'Client Test'): Client
{
    $package = Package::create(['name' => 'Paket Test', 'price' => 100000, 'is_active' => true]);
    $sales = Sales::factory()->create();

    return Client::create([
        'sales_id' => $sales->id,
        'package_id' => $package->id,
        'name' => $name,
        'status' => 'active',
        'billing_due_day' => 15,
        'joined_at' => now(),
    ]);
}

test('a client only sees their own complaints', function () {
    $client = createPortalClientForComplaintTest();
    $other = createPortalClientForComplaintTest('Client Lain');

    $client->complaints()->create(['subject' => 'Punya saya', 'description' => 'A', 'status' => 'open']);
    $other->complaints()->create(['subject' => 'Punya orang lain', 'description' => 'B', 'status' => 'open']);

    $this->actingAs($client, 'client')
        ->get(route('portal.complaints.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('portal/Complaints')
            ->has('complaints', 1)
            ->where('complaints.0.subject', 'Punya saya'),
        );
});

test('a client can file a complaint which starts as open', function () {
    $client = createPortalClientForComplaintTest();

    $this->actingAs($client, 'client')
        ->post(route('portal.complaints.store'), [
            'subject' => 'Internet mati',
            'description' => 'Sejak pagi lampu LOS merah.',
            'status' => 'closed',
        ])
        ->assertRedirect(route('portal.complaints.index'));

    $complaint = Complaint::query()->sole();

    expect($complaint->client_id)->toBe($client->id)
        ->and($complaint->subject)->toBe('Internet mati')
        ->and($complaint->status)->toBe('open');
});

test('a complaint requires a subject and description', function () {
    $client = createPortalClientForComplaintTest();

    $this->actingAs($client, 'client')
        ->post(route('portal.complaints.store'), [])
        ->assertSessionHasErrors(['subject', 'description']);

    expect(Complaint::query()->count())->toBe(0);
});

test('a guest cannot reach the client complaint pages', function () {
    $this->get(route('portal.complaints.index'))->assertRedirect(route('portal.login'));
    $this->post(route('portal.complaints.store'), [
        'subject' => 'X',
        'description' => 'Y',
    ])->assertRedirect(route('portal.login'));
});
