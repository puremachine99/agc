<?php

use App\Models\Client;
use App\Models\Package;
use App\Models\Sales;
use App\Models\Teknisi;
use App\Models\User;
use App\Models\WorkOrder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
});

function prospectJob(string $clientStatus = Client::STATUS_PENDING_INSTALLATION): array
{
    $user = User::factory()->create(['roles' => ['teknisi']]);
    $teknisi = Teknisi::create(['user_id' => $user->id, 'name' => 'Teknisi PSB', 'type' => 'psb']);
    $client = Client::create([
        'sales_id' => Sales::factory()->create()->id,
        'name' => 'Calon Budi',
        'status' => $clientStatus,
        'joined_at' => now(),
    ]);
    $workOrder = WorkOrder::create([
        'client_id' => $client->id,
        'teknisi_id' => $teknisi->id,
        'type' => 'psb',
        'status' => 'pending',
    ]);

    return [$user, $client, $workOrder];
}

test('an admin adds a prospective client with package, location and house photo', function () {
    $package = Package::create(['name' => 'Paket 10', 'price' => 100000, 'is_active' => true]);

    $this->actingAs(User::factory()->create())
        ->post(route('teknisi.prospects.store'), [
            'sales_id' => Sales::factory()->create()->id,
            'name' => 'Calon Andi',
            'package_id' => $package->id,
            'phone' => '08123456789',
            'latitude' => -7.25,
            'longitude' => 112.75,
            'house_photo' => UploadedFile::fake()->image('rumah.jpg'),
        ])
        ->assertSessionHasNoErrors();

    $client = Client::where('name', 'Calon Andi')->sole();

    expect($client->status)->toBe(Client::STATUS_PENDING_INSTALLATION)
        ->and($client->package_id)->toBe($package->id)
        ->and($client->getRawOriginal('house_photo_path'))->not->toBeNull();

    Storage::disk('local')->assertExists($client->getRawOriginal('house_photo_path'));
});

test('a prospect needs a sales and a location with both coordinates', function () {
    $this->actingAs(User::factory()->create())
        ->post(route('teknisi.prospects.store'), ['name' => 'X', 'latitude' => -7.25])
        ->assertSessionHasErrors(['sales_id', 'longitude']);
});

test('the assigned teknisi can correct the prospect and replace the house photo', function () {
    [$user, $client, $workOrder] = prospectJob();
    $client->update(['house_photo_path' => UploadedFile::fake()->image('lama.jpg')->store('house-photos', 'local')]);
    $old = $client->getRawOriginal('house_photo_path');

    $this->actingAs($user)
        ->put(route('teknisi.work-orders.prospect.update', $workOrder), [
            'name' => 'Calon Budi Santoso',
            'phone' => '0899',
            'latitude' => -7.3,
            'longitude' => 112.8,
            'house_photo' => UploadedFile::fake()->image('baru.jpg'),
        ])
        ->assertSessionHasNoErrors();

    $client->refresh();

    expect($client->name)->toBe('Calon Budi Santoso')
        ->and($client->getRawOriginal('house_photo_path'))->not->toBe($old);

    Storage::disk('local')->assertMissing($old);
});

test('another teknisi cannot edit or see the prospect', function () {
    [, , $workOrder] = prospectJob();
    $other = User::factory()->create(['roles' => ['teknisi']]);
    Teknisi::create(['user_id' => $other->id, 'name' => 'Lain', 'type' => 'psb']);

    $this->actingAs($other)
        ->put(route('teknisi.work-orders.prospect.update', $workOrder), ['name' => 'Hack'])
        ->assertForbidden();

    $this->actingAs($other)->get(route('teknisi.work-orders.house-photo', $workOrder))->assertForbidden();
});

test('an installed client is no longer editable as a prospect', function () {
    [$user, , $workOrder] = prospectJob(Client::STATUS_ACTIVE);

    $this->actingAs($user)
        ->put(route('teknisi.work-orders.prospect.update', $workOrder), ['name' => 'Ubah'])
        ->assertForbidden();
});

test('the house photo is served to the assigned teknisi and hidden from the page payload', function () {
    [$user, $client, $workOrder] = prospectJob();
    $client->update(['house_photo_path' => UploadedFile::fake()->image('rumah.jpg')->store('house-photos', 'local')]);

    $this->actingAs($user)->get(route('teknisi.work-orders.house-photo', $workOrder))->assertOk();

    $this->withoutVite()->actingAs($user)->get(route('teknisi.work-orders.index'))
        ->assertInertia(fn ($page) => $page
            ->where('workOrders.0.client.has_house_photo', true)
            ->missing('workOrders.0.client.house_photo_path'));
});
