<?php

use App\Models\Client;
use App\Models\CommissionPayout;
use App\Models\Role;
use App\Models\Sales;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('guests cannot access sales index', function () {
    $this->get(route('sales.index'))->assertRedirect(route('login'));
});

test('sales index renders with hierarchy data', function () {
    $kepala = Sales::factory()->create();
    Sales::factory()->referralOf($kepala)->create();

    $this->actingAs(User::factory()->create())
        ->get(route('sales.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('sales/Index')
            ->has('sales', 2)
            ->has('kepalaOptions', 1),
        );
});

test('a sales referral hierarchy can be assigned', function () {
    $kepala = Sales::factory()->create();
    $referral = Sales::factory()->create();

    $this->actingAs(User::factory()->create())
        ->put(route('sales.update', $referral), [
            'name' => $referral->name,
            'phone' => $referral->phone,
            'status' => 'active',
            'parent_sales_id' => $kepala->id,
        ])
        ->assertRedirect(route('sales.index'));

    expect($referral->fresh()->parent_sales_id)->toBe($kepala->id);
});

test('a sales cannot be assigned a parent that is itself a referral', function () {
    $kepala = Sales::factory()->create();
    $referral = Sales::factory()->referralOf($kepala)->create();
    $other = Sales::factory()->create();

    $this->actingAs(User::factory()->create())
        ->put(route('sales.update', $other), [
            'name' => $other->name,
            'status' => 'active',
            'parent_sales_id' => $referral->id,
        ])
        ->assertSessionHasErrors('parent_sales_id');
});

test('a sales with its own referrals cannot become someone else\'s referral', function () {
    $kepala = Sales::factory()->create();
    Sales::factory()->referralOf($kepala)->create();
    $otherKepala = Sales::factory()->create();

    $this->actingAs(User::factory()->create())
        ->put(route('sales.update', $kepala), [
            'name' => $kepala->name,
            'status' => 'active',
            'parent_sales_id' => $otherKepala->id,
        ])
        ->assertSessionHasErrors('parent_sales_id');
});

test('a sales cannot be its own parent', function () {
    $sales = Sales::factory()->create();

    $this->actingAs(User::factory()->create())
        ->put(route('sales.update', $sales), [
            'name' => $sales->name,
            'status' => 'active',
            'parent_sales_id' => $sales->id,
        ])
        ->assertSessionHasErrors('parent_sales_id');
});

test('a sales status can be set to inactive', function () {
    $sales = Sales::factory()->create(['status' => 'active']);

    $this->actingAs(User::factory()->create())
        ->put(route('sales.update', $sales), [
            'name' => $sales->name,
            'status' => 'inactive',
            'parent_sales_id' => null,
        ])
        ->assertRedirect(route('sales.index'));

    expect($sales->fresh()->status)->toBe('inactive');
});

test('giving a sales a kepala switches their user to the sales referral role, and back when removed', function () {
    $kepala = Sales::factory()->create();
    $user = User::factory()->create(['roles' => ['sales', 'collector']]);
    $sales = Sales::factory()->create(['user_id' => $user->id]);
    $admin = User::factory()->create(['roles' => ['admin']]);

    $this->actingAs($admin)
        ->put(route('sales.update', $sales), ['name' => $sales->name, 'status' => 'active', 'parent_sales_id' => $kepala->id])
        ->assertSessionHasNoErrors();

    expect($user->fresh()->roles)->toBe(['sales_referral', 'collector']);

    $this->actingAs($admin)
        ->put(route('sales.update', $sales), ['name' => $sales->name, 'status' => 'active', 'parent_sales_id' => null])
        ->assertSessionHasNoErrors();

    expect($user->fresh()->roles)->toBe(['sales', 'collector']);
});

test('the sales referral role has its own permissions, without the team pages', function () {
    $role = Role::query()->where('slug', 'sales_referral')->sole();

    expect($role->is_system)->toBeTrue()
        ->and($role->grantedPermissions())->toContain('my_clients.view')
        ->and($role->grantedPermissions())->not->toContain('my_team.view');

    $referral = User::factory()->create(['roles' => ['sales_referral']]);
    Sales::factory()->referralOf(Sales::factory()->create())->create(['user_id' => $referral->id]);

    $this->actingAs($referral)->get(route('sales.team.index'))->assertForbidden();
    $this->actingAs($referral)->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->whereNot('sales', null));
});

function confirmedAdmin(): User
{
    return User::factory()->create(['roles' => ['admin']]);
}

test('an admin can permanently delete a sales that has no transactions, keeping the user account', function () {
    $sales = Sales::factory()->create();

    $this->actingAs(confirmedAdmin())
        ->withSession(['auth.password_confirmed_at' => time()])
        ->delete(route('sales.destroy', $sales))
        ->assertRedirect(route('sales.index'))
        ->assertSessionHasNoErrors();

    expect(Sales::find($sales->id))->toBeNull()
        ->and(User::find($sales->user_id))->not->toBeNull();
});

test('a sales with clients, even trashed ones, cannot be deleted', function () {
    $sales = Sales::factory()->create();
    $client = Client::create(['sales_id' => $sales->id, 'name' => 'Salah Input', 'status' => 'active', 'joined_at' => now()]);
    $client->delete();

    $this->actingAs(confirmedAdmin())
        ->withSession(['auth.password_confirmed_at' => time()])
        ->delete(route('sales.destroy', $sales))
        ->assertSessionHasErrors('sales');

    expect(Sales::find($sales->id))->not->toBeNull();
});

test('a sales with commission history or referrals cannot be deleted', function () {
    $withPayout = Sales::factory()->create();
    CommissionPayout::factory()->create(['sales_id' => $withPayout->id]);
    $kepala = Sales::factory()->create();
    Sales::factory()->referralOf($kepala)->create();

    foreach ([$withPayout, $kepala] as $sales) {
        $this->actingAs(confirmedAdmin())
            ->withSession(['auth.password_confirmed_at' => time()])
            ->delete(route('sales.destroy', $sales))
            ->assertSessionHasErrors('sales');

        expect(Sales::find($sales->id))->not->toBeNull();
    }
});

test('deleting a sales asks for the password first and is admin only', function () {
    $sales = Sales::factory()->create();

    $this->actingAs(confirmedAdmin())
        ->withSession(['auth.password_confirmed_at' => null])
        ->delete(route('sales.destroy', $sales))
        ->assertRedirect(route('password.confirm'));

    $this->actingAs(User::factory()->create(['roles' => ['teknisi']]))
        ->withSession(['auth.password_confirmed_at' => time()])
        ->delete(route('sales.destroy', $sales))
        ->assertForbidden();

    expect(Sales::find($sales->id))->not->toBeNull();
});

test('the sales list tells which rows can still be deleted', function () {
    $clean = Sales::factory()->create(['name' => 'Aaa Bersih']);
    $busy = Sales::factory()->create(['name' => 'Bbb Sibuk']);
    Client::create(['sales_id' => $busy->id, 'name' => 'C', 'status' => 'active', 'joined_at' => now()]);

    $this->actingAs(confirmedAdmin())
        ->get(route('sales.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('sales.0.can_delete', true)
            ->where('sales.1.can_delete', false));
});
