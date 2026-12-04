<?php

use App\Models\User;
use Illuminate\Support\Facades\DB;

function seedBlitarRegions(): void
{
    DB::table('provinces')->insert([
        ['id' => '35', 'name' => 'JAWA TIMUR'],
        ['id' => '31', 'name' => 'DKI JAKARTA'],
    ]);
    DB::table('regencies')->insert([
        ['id' => '3505', 'province_id' => '35', 'name' => 'KABUPATEN BLITAR'],
        ['id' => '3572', 'province_id' => '35', 'name' => 'KOTA BLITAR'],
        ['id' => '3171', 'province_id' => '31', 'name' => 'KOTA JAKARTA SELATAN'],
    ]);
    DB::table('districts')->insert([
        ['id' => '3505180', 'regency_id' => '3505', 'name' => 'SANANKULON'],
    ]);
    DB::table('villages')->insert([
        ['id' => '3505180001', 'district_id' => '3505180', 'name' => 'SANANKULON'],
        ['id' => '3505180002', 'district_id' => '3505180', 'name' => 'BENDOSARI'],
    ]);
}

test('guests cannot load region options', function () {
    $this->getJson(route('regions.provinces'))->assertUnauthorized();
});

test('provinces are listed in title case, keeping the DKI abbreviation', function () {
    seedBlitarRegions();

    $this->actingAs(User::factory()->create(['roles' => ['sales']]))
        ->getJson(route('regions.provinces'))
        ->assertSuccessful()
        ->assertExactJson([
            ['id' => '31', 'name' => 'DKI Jakarta'],
            ['id' => '35', 'name' => 'Jawa Timur'],
        ]);
});

test('each level only lists the children of the chosen parent', function () {
    seedBlitarRegions();
    $this->actingAs(User::factory()->create(['roles' => ['sales']]));

    $this->getJson(route('regions.regencies', '35'))
        ->assertSuccessful()
        ->assertExactJson([
            ['id' => '3505', 'name' => 'Kabupaten Blitar'],
            ['id' => '3572', 'name' => 'Kota Blitar'],
        ]);

    $this->getJson(route('regions.districts', '3505'))
        ->assertExactJson([['id' => '3505180', 'name' => 'Sanankulon']]);

    $this->getJson(route('regions.villages', '3505180'))
        ->assertExactJson([
            ['id' => '3505180002', 'name' => 'Bendosari'],
            ['id' => '3505180001', 'name' => 'Sanankulon'],
        ]);
});

test('an unknown region code returns 404', function () {
    $this->actingAs(User::factory()->create(['roles' => ['sales']]))
        ->getJson(route('regions.regencies', '99'))
        ->assertNotFound();
});

test('region lists must be revalidated by the browser and answer 304 when unchanged', function () {
    seedBlitarRegions();
    $user = User::factory()->create(['roles' => ['sales']]);

    $response = $this->actingAs($user)->getJson(route('regions.provinces'))->assertOk();

    expect($response->headers->getCacheControlDirective('no-cache'))->toBeTrue()
        ->and($response->headers->hasCacheControlDirective('max-age'))->toBeFalse();

    $etag = $response->headers->get('ETag');

    $this->actingAs($user)
        ->getJson(route('regions.provinces'), ['If-None-Match' => $etag])
        ->assertStatus(304);

    DB::table('provinces')->insert(['id' => '36', 'name' => 'BANTEN']);

    $this->actingAs($user)
        ->getJson(route('regions.provinces'), ['If-None-Match' => $etag])
        ->assertOk()
        ->assertJsonCount(3);
});
