<?php

use App\Console\Commands\NotifyDueInvoices;
use App\Models\Client;
use App\Models\CollectorList;
use App\Models\Commission;
use App\Models\Complaint;
use App\Models\Invoice;
use App\Models\Package;
use App\Models\Sales;
use App\Models\Teknisi;
use App\Models\User;
use App\Notifications\CommissionPaid;
use App\Notifications\InvoiceDueSoonDigest;
use App\Notifications\NewComplaint;
use App\Notifications\WorkOrderAssigned;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

function notifTestClient(): Client
{
    $salesId = DB::table('sales')->insertGetId([
        'user_id' => User::factory()->create()->id,
        'name' => 'Sales Test',
        'status' => 'active',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $package = Package::create(['name' => 'Paket Test', 'price' => 100000, 'is_active' => true]);

    return Client::create([
        'sales_id' => $salesId,
        'package_id' => $package->id,
        'name' => 'Client Test',
        'status' => 'active',
        'joined_at' => now(),
    ]);
}

test('creating a work order with a teknisi assigned notifies that teknisi', function () {
    Notification::fake();

    $teknisiUser = User::factory()->create(['roles' => ['teknisi']]);
    $teknisi = Teknisi::create(['user_id' => $teknisiUser->id, 'name' => 'Teknisi Test', 'type' => 'psb']);
    $client = notifTestClient();

    $this->actingAs(User::factory()->create())
        ->post(route('teknisi.work-orders.store'), [
            'client_id' => $client->id,
            'teknisi_id' => $teknisi->id,
            'type' => 'psb',
            'status' => 'pending',
        ])
        ->assertRedirect(route('teknisi.work-orders.index'));

    Notification::assertSentTo($teknisiUser, WorkOrderAssigned::class);
});

test('creating a work order without a teknisi sends no notification', function () {
    Notification::fake();

    $client = notifTestClient();

    $this->actingAs(User::factory()->create())
        ->post(route('teknisi.work-orders.store'), [
            'client_id' => $client->id,
            'teknisi_id' => '',
            'type' => 'psb',
            'status' => 'pending',
        ])
        ->assertRedirect(route('teknisi.work-orders.index'));

    Notification::assertNothingSent();
});

test('marking a commission as paid notifies the earning sales', function () {
    Notification::fake();

    $salesUser = User::factory()->create(['roles' => ['sales']]);
    $sales = Sales::factory()->create(['user_id' => $salesUser->id]);
    $client = notifTestClient();

    $commission = Commission::create([
        'sales_id' => $sales->id,
        'client_id' => $client->id,
        'type' => 'monthly',
        'amount' => 15000,
        'status' => 'pending',
    ]);

    $this->actingAs(User::factory()->create(['roles' => ['admin']]))
        ->patch(route('sales.commissions.mark-paid', $commission))
        ->assertRedirect();

    Notification::assertSentTo($salesUser, CommissionPaid::class);
});

test('a new complaint notifies every admin', function () {
    Notification::fake();

    $admin1 = User::factory()->create(['roles' => ['admin']]);
    $admin2 = User::factory()->create(['roles' => ['admin']]);
    $nonAdmin = User::factory()->create(['roles' => ['sales']]);
    $client = notifTestClient();

    Complaint::create([
        'client_id' => $client->id,
        'subject' => 'Internet lambat',
        'description' => 'Koneksi lambat sejak kemarin.',
        'status' => 'open',
    ]);

    Notification::assertSentTo($admin1, NewComplaint::class);
    Notification::assertSentTo($admin2, NewComplaint::class);
    Notification::assertNotSentTo($nonAdmin, NewComplaint::class);
});

test('the due-invoices command sends one digest per collector with invoices due soon', function () {
    Notification::fake();

    $collector = User::factory()->create(['roles' => ['collector']]);
    $list = CollectorList::create(['name' => 'List Test', 'collector_id' => $collector->id]);

    $clientOne = notifTestClient();
    $clientOne->update(['collector_list_id' => $list->id]);
    Invoice::create([
        'client_id' => $clientOne->id,
        'period_month' => now()->month,
        'period_year' => now()->year,
        'amount' => 100000,
        'status' => 'unpaid',
        'due_date' => now()->addDay(),
    ]);

    $clientTwo = notifTestClient();
    $clientTwo->update(['collector_list_id' => $list->id]);
    Invoice::create([
        'client_id' => $clientTwo->id,
        'period_month' => now()->month,
        'period_year' => now()->year,
        'amount' => 50000,
        'status' => 'unpaid',
        'due_date' => now()->addDay(),
    ]);

    // Not due soon — should be excluded.
    $clientThree = notifTestClient();
    $clientThree->update(['collector_list_id' => $list->id]);
    Invoice::create([
        'client_id' => $clientThree->id,
        'period_month' => now()->month,
        'period_year' => now()->year,
        'amount' => 75000,
        'status' => 'unpaid',
        'due_date' => now()->addDays(10),
    ]);

    // Unassigned — should be excluded (nobody to notify).
    Invoice::create([
        'client_id' => notifTestClient()->id,
        'period_month' => now()->month,
        'period_year' => now()->year,
        'amount' => 20000,
        'status' => 'unpaid',
        'due_date' => now()->addDay(),
    ]);

    $this->artisan(NotifyDueInvoices::class)->assertSuccessful();

    Notification::assertSentTo($collector, InvoiceDueSoonDigest::class);
    Notification::assertCount(1);
});

test('a user can mark their own notification as read', function () {
    $user = User::factory()->create();
    $notification = $user->notifications()->create([
        'id' => (string) Illuminate\Support\Str::uuid(),
        'type' => WorkOrderAssigned::class,
        'data' => ['title' => 'Test', 'message' => 'Test', 'url' => null],
    ]);

    $this->actingAs($user)
        ->patch(route('notifications.read', $notification))
        ->assertRedirect();

    expect($notification->fresh()->read_at)->not->toBeNull();
});

test('a user cannot mark another user\'s notification as read', function () {
    $owner = User::factory()->create();
    $intruder = User::factory()->create();

    $notification = $owner->notifications()->create([
        'id' => (string) Illuminate\Support\Str::uuid(),
        'type' => WorkOrderAssigned::class,
        'data' => ['title' => 'Test', 'message' => 'Test', 'url' => null],
    ]);

    $this->actingAs($intruder)
        ->patch(route('notifications.read', $notification))
        ->assertForbidden();

    expect($notification->fresh()->read_at)->toBeNull();
});

test('a user can mark all of their notifications as read at once', function () {
    $user = User::factory()->create();

    foreach (range(1, 3) as $i) {
        $user->notifications()->create([
            'id' => (string) Illuminate\Support\Str::uuid(),
            'type' => WorkOrderAssigned::class,
            'data' => ['title' => "Test {$i}", 'message' => 'Test', 'url' => null],
        ]);
    }

    $this->actingAs($user)
        ->post(route('notifications.read-all'))
        ->assertRedirect();

    expect($user->unreadNotifications()->count())->toBe(0);
});

test('the unread notifications count and latest items are shared on every inertia page', function () {
    $user = User::factory()->create();
    $user->notifications()->create([
        'id' => (string) Illuminate\Support\Str::uuid(),
        'type' => WorkOrderAssigned::class,
        'data' => ['title' => 'Test', 'message' => 'Halo', 'url' => null],
    ]);

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('notifications.unreadCount', 1)
            ->has('notifications.items', 1)
            ->where('notifications.items.0.title', 'Test'),
        );
});
