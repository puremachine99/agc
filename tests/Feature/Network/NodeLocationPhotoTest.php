<?php

use App\Models\Odc;
use App\Models\Odp;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(fn () => withoutJointLosses());

test('an odc and an odp get a location photo stored on the google disk', function (string $type) {
    Storage::fake('public');
    $node = $type === 'odc' ? Odc::factory()->create() : Odp::factory()->create();
    $user = User::factory()->create(['roles' => ['admin']]);

    $this->actingAs($user)
        ->postJson(route("network.{$type}s.photo.store", $node), ['foto' => UploadedFile::fake()->image('box.jpg')])
        ->assertOk()
        ->assertJson(['success' => true]);

    expect($node->fresh()->foto_link)->not->toBeNull()
        ->and($node->fresh()->updated_by)->toBe($user->id)
        ->and(Storage::disk('public')->allFiles("{$type}-photos"))->toHaveCount(1);
})->with(['odc', 'odp']);

test('a location photo can be replaced and removed, cleaning up the stored file', function (string $type) {
    Storage::fake('public');
    $node = $type === 'odc' ? Odc::factory()->create() : Odp::factory()->create();
    $this->actingAs(User::factory()->create(['roles' => ['admin']]));

    $this->postJson(route("network.{$type}s.photo.store", $node), ['foto' => UploadedFile::fake()->image('lama.jpg')])->assertOk();
    $this->postJson(route("network.{$type}s.photo.store", $node), ['foto' => UploadedFile::fake()->image('baru.jpg')])->assertOk();

    expect(Storage::disk('public')->allFiles("{$type}-photos"))->toHaveCount(1);

    $this->deleteJson(route("network.{$type}s.photo.destroy", $node))->assertOk();

    expect($node->fresh()->foto_link)->toBeNull()
        ->and(Storage::disk('public')->allFiles("{$type}-photos"))->toHaveCount(0);
})->with(['odc', 'odp']);

test('only an image is accepted as a location photo', function () {
    Storage::fake('public');
    $odp = Odp::factory()->create();

    $this->actingAs(User::factory()->create(['roles' => ['admin']]))
        ->postJson(route('network.odps.photo.store', $odp), ['foto' => UploadedFile::fake()->create('catatan.pdf', 10, 'application/pdf')])
        ->assertJsonValidationErrors('foto');

    expect($odp->fresh()->foto_link)->toBeNull();
});

test('changing a location photo needs the network update permission', function () {
    Storage::fake('public');
    $odp = Odp::factory()->create();

    $this->actingAs(User::factory()->create(['roles' => ['collector']]))
        ->postJson(route('network.odps.photo.store', $odp), ['foto' => UploadedFile::fake()->image('box.jpg')])
        ->assertForbidden();

    expect($odp->fresh()->foto_link)->toBeNull();
});

test('the pinned location and address of an odp are saved and sent to the topology', function () {
    $odp = Odp::factory()->create();
    $admin = User::factory()->create(['roles' => ['admin']]);

    $this->actingAs($admin)
        ->putJson(route('network.odps.update', $odp), [
            'odc_id' => $odp->odc_id,
            'code' => $odp->code,
            'name' => $odp->name,
            'latitude' => -8.1001,
            'longitude' => 112.2002,
            'capacity_ports' => $odp->capacity_ports,
            'address' => 'Depan Masjid Al-Ikhlas, tiang ke-3',
            'status' => 'active',
        ])
        ->assertOk();

    expect($odp->fresh())
        ->latitude->toBe(-8.1001)
        ->longitude->toBe(112.2002)
        ->address->toBe('Depan Masjid Al-Ikhlas, tiang ke-3');

    $this->actingAs($admin)
        ->get(route('network.topology'))
        ->assertInertia(fn ($page) => $page->where('olts.0.odcs.0.odps.0.address', 'Depan Masjid Al-Ikhlas, tiang ke-3')
            ->has('olts.0.odcs.0.odps.0.foto_link'));
});
