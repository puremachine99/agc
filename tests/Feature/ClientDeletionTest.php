<?php

use App\Models\Client;
use App\Models\ClientPhoto;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\User;
use App\Models\WorkOrder;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

function deletableClient(string $name = 'Salah Input'): Client
{
    $salesId = DB::table('sales')->insertGetId([
        'user_id' => User::factory()->create()->id,
        'name' => 'Sales Test',
        'status' => 'active',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    return Client::create(['sales_id' => $salesId, 'name' => $name, 'status' => 'active', 'joined_at' => now()]);
}

function invoiceOf(Client $client, string $status = 'unpaid'): Invoice
{
    return Invoice::create([
        'client_id' => $client->id, 'period_month' => 11, 'period_year' => 2026,
        'amount' => 100000, 'status' => $status, 'due_date' => now(),
        'paid_at' => $status === 'paid' ? now() : null,
    ]);
}

test('a client can be moved to the trash and restored', function () {
    $client = deletableClient();
    $admin = User::factory()->create();

    $this->actingAs($admin)->delete(route('clients.destroy', $client))->assertSessionHasNoErrors();

    expect(Client::find($client->id))->toBeNull()
        ->and(Client::withTrashed()->find($client->id)->trashed())->toBeTrue();

    $this->actingAs($admin)->patch(route('clients.restore', $client))->assertSessionHasNoErrors();

    expect(Client::find($client->id))->not->toBeNull();
});

test('a client with an unpaid bill cannot be moved to the trash', function () {
    $client = deletableClient();
    invoiceOf($client);

    $this->actingAs(User::factory()->create())
        ->delete(route('clients.destroy', $client))
        ->assertSessionHasErrors('client');

    expect($client->fresh()->trashed())->toBeFalse();
});

test('the client list hides trashed clients and shows them in the trash view', function () {
    deletableClient('Masih Ada');
    deletableClient('Sudah Dihapus')->delete();

    $this->actingAs(User::factory()->create())
        ->get(route('clients.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->has('clients.data', 1)
            ->where('clients.data.0.name', 'Masih Ada')
            ->where('trashedCount', 1));

    $this->actingAs(User::factory()->create())
        ->get(route('clients.index', ['trashed' => '1']))
        ->assertInertia(fn (Assert $page) => $page
            ->has('clients.data', 1)
            ->where('clients.data.0.name', 'Sudah Dihapus'));
});

test('invoices of a trashed client still show its name', function () {
    $client = deletableClient('Pernah Langganan');
    $invoice = invoiceOf($client, 'paid');
    $client->delete();

    expect($invoice->fresh()->client->name)->toBe('Pernah Langganan');
});

test('a trashed client entered by mistake can be deleted for good with its invoices and photos', function () {
    $client = deletableClient();
    invoiceOf($client, 'paid');
    ClientPhoto::create(['client_id' => $client->id, 'foto_link' => 'https://example.com/rumah.jpg']);
    $client->delete();

    $this->actingAs(User::factory()->create())
        ->withSession(['auth.password_confirmed_at' => time()])
        ->delete(route('clients.force-destroy', $client))
        ->assertSessionHasNoErrors();

    expect(Client::withTrashed()->find($client->id))->toBeNull()
        ->and(Invoice::count())->toBe(0)
        ->and(ClientPhoto::count())->toBe(0);
});

test('a client must be in the trash before it can be deleted for good', function () {
    $client = deletableClient();

    $this->actingAs(User::factory()->create())
        ->withSession(['auth.password_confirmed_at' => time()])
        ->delete(route('clients.force-destroy', $client))
        ->assertSessionHasErrors('client');

    expect(Client::find($client->id))->not->toBeNull();
});

test('a client with payments or a finished work order cannot be deleted for good', function () {
    $paying = deletableClient('Pernah Bayar');
    $invoice = invoiceOf($paying, 'paid');
    Payment::create(['invoice_id' => $invoice->id, 'method' => 'cash', 'amount' => 100000, 'paid_at' => now()]);
    $paying->delete();

    $installed = deletableClient('Sudah Dipasang');
    WorkOrder::create(['client_id' => $installed->id, 'type' => 'psb', 'status' => 'completed', 'completed_at' => now()]);
    $installed->delete();

    foreach ([$paying, $installed] as $client) {
        $this->actingAs(User::factory()->create())
            ->withSession(['auth.password_confirmed_at' => time()])
            ->delete(route('clients.force-destroy', $client))
            ->assertSessionHasErrors('client');

        expect(Client::withTrashed()->find($client->id))->not->toBeNull();
    }
});

test('deleting for good asks for the password and needs its own permission', function () {
    $client = deletableClient();
    $client->delete();

    $this->actingAs(User::factory()->create(['roles' => ['collector']]))
        ->delete(route('clients.force-destroy', $client))
        ->assertForbidden();

    $this->withSession(['auth.password_confirmed_at' => null])
        ->actingAs(User::factory()->create(['roles' => ['admin']]))
        ->delete(route('clients.force-destroy', $client))
        ->assertRedirect(route('password.confirm'));

    expect(Client::withTrashed()->find($client->id))->not->toBeNull();
});
