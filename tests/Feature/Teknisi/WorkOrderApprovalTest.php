<?php

use App\Models\Client;
use App\Models\DamageItem;
use App\Models\Package;
use App\Models\Sales;
use App\Models\Teknisi;
use App\Models\User;
use App\Models\WorkOrder;
use App\Notifications\WorkOrderAwaitingApproval;
use App\Notifications\WorkOrderReviewed;
use Illuminate\Support\Facades\Notification;

/**
 * @return array{0: User, 1: WorkOrder, 2: Client}
 */
function approvalJob(string $status = 'in_progress'): array
{
    $user = User::factory()->create(['roles' => ['teknisi']]);
    $teknisi = Teknisi::create(['user_id' => $user->id, 'name' => 'Teknisi PSB', 'type' => 'psb']);
    $client = Client::create([
        'sales_id' => Sales::factory()->create()->id,
        'name' => 'Calon Budi',
        'status' => Client::STATUS_PENDING_INSTALLATION,
        'joined_at' => now(),
    ]);
    $workOrder = WorkOrder::create([
        'client_id' => $client->id,
        'teknisi_id' => $teknisi->id,
        'type' => 'psb',
        'status' => $status,
    ]);

    return [$user, $workOrder, $client];
}

function markDone(WorkOrder $workOrder): array
{
    return [
        'client_id' => $workOrder->client_id,
        'teknisi_id' => $workOrder->teknisi_id,
        'type' => $workOrder->type,
        'status' => 'completed',
        // What a teknisi must fill in to finish an installation.
        'package_id' => Package::query()->value('id') ?? Package::create(['name' => 'Paket Test', 'price' => 100000, 'is_active' => true])->id,
        'router_ip' => '172.20.33.99',
    ];
}

test('a teknisi marking a job done sends it for ACC instead of closing it', function () {
    Notification::fake();
    [$user, $workOrder, $client] = approvalJob();
    $approver = User::factory()->create(['roles' => ['admin']]);

    $this->actingAs($user)
        ->put(route('teknisi.work-orders.update', $workOrder), markDone($workOrder))
        ->assertSessionHasNoErrors();

    expect($workOrder->fresh()->status)->toBe('awaiting_approval')
        ->and($workOrder->fresh()->completed_at)->toBeNull()
        ->and($client->fresh()->status)->toBe(Client::STATUS_PENDING_INSTALLATION);

    Notification::assertSentTo($approver, WorkOrderAwaitingApproval::class);
});

test('the admin approves a job as clear, which closes it and activates the installed client', function () {
    Notification::fake();
    [$user, $workOrder, $client] = approvalJob('awaiting_approval');
    $admin = User::factory()->create(['roles' => ['admin']]);

    $this->actingAs($admin)
        ->patch(route('teknisi.work-orders.approve', $workOrder))
        ->assertSessionHasNoErrors();

    $workOrder->refresh();

    expect($workOrder->status)->toBe('completed')
        ->and($workOrder->completed_at)->not->toBeNull()
        ->and($workOrder->reviewed_by)->toBe($admin->id)
        ->and($client->fresh()->status)->toBe(Client::STATUS_ACTIVE);

    Notification::assertSentTo($user, WorkOrderReviewed::class);
});

test('the admin sends a job back as not clear with a note the teknisi is told about', function () {
    Notification::fake();
    [$user, $workOrder] = approvalJob('awaiting_approval');

    $this->actingAs(User::factory()->create(['roles' => ['admin']]))
        ->patch(route('teknisi.work-orders.reject', $workOrder), ['review_note' => 'Redaman masih -28, cek konektor.'])
        ->assertSessionHasNoErrors();

    $workOrder->refresh();

    expect($workOrder->status)->toBe('in_progress')
        ->and($workOrder->review_note)->toBe('Redaman masih -28, cek konektor.');

    Notification::assertSentTo($user, WorkOrderReviewed::class, fn (WorkOrderReviewed $notification) => str_contains(
        $notification->toDatabase($user)['message'],
        'Redaman masih -28',
    ));
});

test('sending back needs a note and only works on a job waiting for ACC', function () {
    [, $workOrder] = approvalJob('awaiting_approval');
    $admin = User::factory()->create(['roles' => ['admin']]);

    $this->actingAs($admin)
        ->patch(route('teknisi.work-orders.reject', $workOrder), ['review_note' => ''])
        ->assertSessionHasErrors('review_note');

    [, $inProgress] = approvalJob('in_progress');

    $this->actingAs($admin)
        ->patch(route('teknisi.work-orders.approve', $inProgress))
        ->assertSessionHasErrors('status');

    expect($inProgress->fresh()->status)->toBe('in_progress');
});

test('a teknisi cannot approve their own job', function () {
    [$user, $workOrder] = approvalJob('awaiting_approval');

    $this->actingAs($user)
        ->patch(route('teknisi.work-orders.approve', $workOrder))
        ->assertForbidden();

    expect($workOrder->fresh()->status)->toBe('awaiting_approval');
});

test('whoever may approve still closes a job directly', function () {
    [, $workOrder] = approvalJob();

    $this->actingAs(User::factory()->create(['roles' => ['admin']]))
        ->put(route('teknisi.work-orders.update', $workOrder), markDone($workOrder))
        ->assertSessionHasNoErrors();

    expect($workOrder->fresh()->status)->toBe('completed');
});

test('a modem swap cannot be finished without a new serial number, which reaches the client on ACC', function () {
    [$user, $workOrder, $client] = approvalJob();
    $workOrder->update(['type' => 'maintenance']);
    $client->update(['status' => Client::STATUS_ACTIVE, 'modem_sn' => 'OLD123']);
    $swap = DamageItem::create(['name' => 'Ganti modem', 'category' => 'repair', 'requires_modem_sn' => true, 'cost' => 0, 'is_active' => true]);

    $payload = [...markDone($workOrder->fresh()), 'items' => [['damage_item_id' => $swap->id]]];

    $this->actingAs($user)->put(route('teknisi.work-orders.update', $workOrder), $payload)
        ->assertSessionHasErrors('modem_sn');

    $this->actingAs($user)->put(route('teknisi.work-orders.update', $workOrder), [...$payload, 'modem_sn' => 'old123'])
        ->assertSessionHasErrors('modem_sn');

    $this->actingAs($user)->put(route('teknisi.work-orders.update', $workOrder), [...$payload, 'modem_sn' => 'NEW999'])
        ->assertSessionHasNoErrors();

    expect($workOrder->fresh()->status)->toBe('awaiting_approval')
        ->and($workOrder->detail->previous_modem_sn)->toBe('OLD123');

    $this->actingAs(User::factory()->create(['roles' => ['admin']]))
        ->patch(route('teknisi.work-orders.approve', $workOrder))
        ->assertSessionHasNoErrors();

    expect($client->fresh()->modem_sn)->toBe('NEW999');
});

test('the admin plans what to bring when creating a job, and a PSB takes no equipment', function () {
    [, $workOrder, $client] = approvalJob();
    $router = DamageItem::create(['name' => 'Router tambahan', 'category' => 'equipment', 'cost' => 0, 'is_active' => true]);
    $adaptor = DamageItem::create(['name' => 'Ganti adaptor', 'category' => 'repair', 'cost' => 0, 'is_active' => true]);

    $this->actingAs(User::factory()->create(['roles' => ['admin']]))
        ->post(route('teknisi.work-orders.store'), [
            'client_id' => $client->id,
            'teknisi_id' => $workOrder->teknisi_id,
            'type' => 'psb',
            'status' => 'pending',
            'items' => [['damage_item_id' => $router->id], ['damage_item_id' => $adaptor->id]],
        ])
        ->assertSessionHasNoErrors();

    $created = WorkOrder::latest('id')->first();

    expect($created->items()->count())->toBe(0);
});

test('a teknisi cannot finish an installation without the package and the router IP', function () {
    [$user, $workOrder, $client] = approvalJob();

    $this->actingAs($user)
        ->put(route('teknisi.work-orders.update', $workOrder), [
            'client_id' => $workOrder->client_id,
            'teknisi_id' => $workOrder->teknisi_id,
            'type' => 'psb',
            'status' => 'completed',
        ])
        ->assertSessionHasErrors(['package_id', 'router_ip']);

    expect($workOrder->fresh()->status)->toBe('in_progress');
});

test('a teknisi finishing an installation saves the package on the new client, the rest stays optional', function () {
    Notification::fake();
    [$user, $workOrder, $client] = approvalJob();
    $package = Package::create(['name' => 'Paket 20', 'price' => 150000, 'is_active' => true]);

    $this->actingAs($user)
        ->put(route('teknisi.work-orders.update', $workOrder), [
            ...markDone($workOrder),
            'package_id' => $package->id,
            'router_ip' => '172.20.33.50',
        ])
        ->assertSessionHasNoErrors();

    expect($workOrder->fresh()->status)->toBe('awaiting_approval')
        ->and($client->fresh()->package_id)->toBe($package->id);
});

test('a teknisi can still save a PSB in progress without the package and IP', function () {
    [$user, $workOrder] = approvalJob('pending');

    $this->actingAs($user)
        ->put(route('teknisi.work-orders.update', $workOrder), [
            'client_id' => $workOrder->client_id,
            'teknisi_id' => $workOrder->teknisi_id,
            'type' => 'psb',
            'status' => 'in_progress',
        ])
        ->assertSessionHasNoErrors();

    expect($workOrder->fresh()->status)->toBe('in_progress');
});
