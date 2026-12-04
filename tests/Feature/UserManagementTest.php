<?php

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

test('guests cannot access user index', function () {
    $this->get(route('users.index'))->assertRedirect(route('login'));
});

test('user index renders with roles and linked sales/teknisi info', function () {
    $salesUser = User::factory()->create(['roles' => ['sales']]);
    DB::table('sales')->insert([
        'user_id' => $salesUser->id,
        'name' => $salesUser->name,
        'status' => 'active',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->actingAs(User::factory()->create(['roles' => ['admin']]))
        ->get(route('users.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('users/Index')
            ->has('users', 2)
        );
});

test('creating a sales user automatically creates a sales record', function () {
    $this->actingAs(User::factory()->create(['roles' => ['admin']]))
        ->post(route('users.store'), [
            'name' => 'Budi Sales',
            'email' => 'budi.sales@rtrwnet.test',
            'phone' => '081234567890',
            'password' => 'password123',
            'roles' => ['sales'],
        ])
        ->assertRedirect(route('users.index'));

    $user = User::where('email', 'budi.sales@rtrwnet.test')->firstOrFail();

    expect($user->roles)->toBe(['sales']);
    $this->assertDatabaseHas('sales', ['user_id' => $user->id, 'status' => 'active']);
});

test('creating a teknisi user requires and stores a teknisi type', function () {
    $this->actingAs(User::factory()->create(['roles' => ['admin']]))
        ->post(route('users.store'), [
            'name' => 'Budi Teknisi',
            'email' => 'budi.teknisi@rtrwnet.test',
            'password' => 'password123',
            'roles' => ['teknisi'],
        ])
        ->assertSessionHasErrors('teknisi_type');

    $this->actingAs(User::factory()->create(['roles' => ['admin']]))
        ->post(route('users.store'), [
            'name' => 'Budi Teknisi',
            'email' => 'budi.teknisi@rtrwnet.test',
            'password' => 'password123',
            'roles' => ['teknisi'],
            'teknisi_type' => 'psb',
        ])
        ->assertRedirect(route('users.index'));

    $user = User::where('email', 'budi.teknisi@rtrwnet.test')->firstOrFail();

    $this->assertDatabaseHas('teknisi', ['user_id' => $user->id, 'type' => 'psb']);
});

test('a user can hold multiple roles at once and gets both a sales and teknisi record', function () {
    $this->actingAs(User::factory()->create(['roles' => ['admin']]))
        ->post(route('users.store'), [
            'name' => 'Budi Multi',
            'email' => 'budi.multi@rtrwnet.test',
            'password' => 'password123',
            'roles' => ['sales', 'teknisi'],
            'teknisi_type' => 'maintenance',
        ])
        ->assertRedirect(route('users.index'));

    $user = User::where('email', 'budi.multi@rtrwnet.test')->firstOrFail();

    expect($user->roles)->toBe(['sales', 'teknisi']);
    expect($user->hasRole('sales'))->toBeTrue();
    expect($user->hasRole('teknisi'))->toBeTrue();
    $this->assertDatabaseHas('sales', ['user_id' => $user->id, 'status' => 'active']);
    $this->assertDatabaseHas('teknisi', ['user_id' => $user->id, 'type' => 'maintenance']);
});

test('removing the sales role deactivates the old sales record', function () {
    $user = User::factory()->create(['roles' => ['sales'], 'phone' => '081200000000']);
    DB::table('sales')->insert([
        'user_id' => $user->id,
        'name' => $user->name,
        'status' => 'active',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->actingAs(User::factory()->create(['roles' => ['admin']]))
        ->put(route('users.update', $user), [
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $user->phone,
            'roles' => ['teknisi'],
            'teknisi_type' => 'maintenance',
        ])
        ->assertRedirect(route('users.index'));

    $this->assertDatabaseHas('sales', ['user_id' => $user->id, 'status' => 'inactive']);
    $this->assertDatabaseHas('teknisi', ['user_id' => $user->id, 'type' => 'maintenance']);
    expect($user->fresh()->roles)->toBe(['teknisi']);
});

test('a user with clients as sales cannot be deleted', function () {
    $user = User::factory()->create(['roles' => ['sales']]);
    $salesId = DB::table('sales')->insertGetId([
        'user_id' => $user->id,
        'name' => $user->name,
        'status' => 'active',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $packageId = DB::table('packages')->insertGetId([
        'name' => 'Paket Test',
        'price' => 100000,
        'is_active' => true,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    DB::table('clients')->insert([
        'sales_id' => $salesId,
        'package_id' => $packageId,
        'name' => 'Client Test',
        'status' => 'active',
        'joined_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->actingAs(User::factory()->create(['roles' => ['admin']]))
        ->delete(route('users.destroy', $user))
        ->assertRedirect(route('users.index'));

    $this->assertDatabaseHas('users', ['id' => $user->id]);
});

test('a user without dependent records can be deleted', function () {
    $user = User::factory()->create(['roles' => ['collector']]);

    $this->actingAs(User::factory()->create(['roles' => ['admin']]))
        ->delete(route('users.destroy', $user))
        ->assertRedirect(route('users.index'));

    $this->assertDatabaseMissing('users', ['id' => $user->id]);
});
