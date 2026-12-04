<?php

use App\Models\Client;
use App\Models\Complaint;
use App\Models\Package;
use App\Models\Role;
use App\Models\Sales;
use App\Models\User;
use App\Notifications\NewComplaint;
use App\Services\Authorization\PermissionCatalog;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * @param  list<string>  $permissions
 */
function userWithPermissions(array $permissions, string $slug = 'kasir'): User
{
    Role::factory()->withPermissions($permissions)->create(['slug' => $slug, 'name' => ucfirst($slug)]);

    return User::factory()->create(['roles' => [$slug]]);
}

test('the catalog has unique permission keys and every key belongs to its module', function () {
    $keys = PermissionCatalog::all();

    expect($keys)->toBe(array_values(array_unique($keys)));

    foreach (PermissionCatalog::GROUPS as $group) {
        foreach ($group['modules'] as $module) {
            foreach (array_keys($module['permissions']) as $key) {
                expect($key)->toStartWith($module['key'].'.');
            }
        }
    }
});

test('normalizing drops unknown keys and adds the page view permission for granted actions', function () {
    expect(PermissionCatalog::normalize(['clients.create', 'bogus.permission', 'clients.create', 42]))
        ->toBe(['clients.view', 'clients.create']);
});

test('a custom role opens only the pages it was granted', function () {
    $kasir = userWithPermissions(['invoices.view', 'payments.view', 'collector.collect_cash']);

    $this->actingAs($kasir)->get(route('billing.invoices'))->assertOk();
    $this->actingAs($kasir)->get(route('billing.payments'))->assertOk();

    foreach (['clients.index', 'users.index', 'finance.dashboard', 'roles.index', 'billing.collector-lists.index', 'reports.index'] as $routeName) {
        $this->actingAs($kasir)->get(route($routeName))->assertForbidden();
    }
});

test('an action permission alone also opens its page', function () {
    $user = userWithPermissions(['clients.create']);

    $this->actingAs($user)->get(route('clients.index'))->assertOk();
});

test('each action on a page is checked separately', function () {
    $user = userWithPermissions(['damage_items.view', 'damage_items.create']);

    $this->actingAs($user)
        ->post(route('damage-items.store'), ['name' => 'Kabel putus', 'cost' => 10000, 'is_active' => true])
        ->assertSessionHasNoErrors();

    $item = DB::table('damage_items')->first();

    $this->actingAs($user)
        ->delete(route('damage-items.destroy', $item->id))
        ->assertForbidden();

    expect(DB::table('damage_items')->count())->toBe(1);
});

test('permissions from several roles are combined', function () {
    Role::factory()->withPermissions(['invoices.view'])->create(['slug' => 'billing_viewer']);
    Role::factory()->withPermissions(['expenses.view'])->create(['slug' => 'expense_viewer']);
    $user = User::factory()->create(['roles' => ['billing_viewer', 'expense_viewer']]);

    $this->actingAs($user)->get(route('billing.invoices'))->assertOk();
    $this->actingAs($user)->get(route('finance.operasional'))->assertOk();
    $this->actingAs($user)->get(route('billing.payments'))->assertForbidden();
});

test('editing a built-in role changes what its users can open', function () {
    $sales = User::factory()->create(['roles' => ['sales']]);

    $this->actingAs($sales)->get(route('packages.index'))->assertOk();

    $role = Role::query()->where('slug', 'sales')->sole();
    $role->update(['permissions' => array_values(array_diff($role->permissions, ['packages.view', 'packages.create', 'packages.update', 'packages.delete']))]);

    $this->actingAs($sales->fresh())->get(route('packages.index'))->assertForbidden();
});

test('a user with an unknown role slug has no access', function () {
    $user = User::factory()->create(['roles' => ['does_not_exist']]);

    $this->actingAs($user)->get(route('complaints.index'))->assertForbidden();
    expect($user->permissions())->toBe([]);
});

test('the admin role always has every permission, including ones without a role entry', function () {
    $admin = User::factory()->create(['roles' => ['admin']]);

    expect($admin->isSuperAdmin())->toBeTrue()
        ->and($admin->permissions())->toBe(PermissionCatalog::all());

    $this->actingAs($admin)->get(route('roles.index'))->assertOk();
});

test('the effective permissions are shared with the frontend', function () {
    $user = userWithPermissions(['expenses.create']);

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('auth.permissions', ['expenses.view', 'expenses.create'])
            ->where('auth.isSuperAdmin', false)
            ->where('auth.profiles.sales', false),
        );
});

test('the business summary on the dashboard needs its permission', function () {
    $this->actingAs(userWithPermissions(['complaints.view']))
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->where('admin', null));

    $this->actingAs(userWithPermissions(['dashboard.business_summary'], 'owner'))
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->whereNot('admin', null));
});

test('packages.manage_all decides whether every sales pricelist is visible', function () {
    $sales = Sales::factory()->create();
    Package::create(['name' => 'Umum', 'price' => 100000, 'is_active' => true]);
    Package::create(['name' => 'Milik Sales', 'price' => 110000, 'is_active' => true])->sales()->attach($sales);

    $this->actingAs(userWithPermissions(['packages.view', 'packages.manage_all'], 'pricing'))
        ->get(route('packages.index'))
        ->assertInertia(fn (Assert $page) => $page->has('packages', 2)->has('salesOptions', 1));

    $this->actingAs(userWithPermissions(['packages.view'], 'viewer'))
        ->get(route('packages.index'))
        ->assertInertia(fn (Assert $page) => $page->has('packages', 1)->where('packages.0.name', 'Umum'));
});

test('complaint permissions are exposed separately to the page', function () {
    $this->actingAs(userWithPermissions(['complaints.view', 'complaints.update_status']))
        ->get(route('complaints.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('canCreate', false)
            ->where('canUpdateStatus', true)
            ->has('clientOptions', 0),
        );
});

test('new complaints notify every user who can handle them', function () {
    Notification::fake();

    $handler = userWithPermissions(['complaints.update_status'], 'cs');
    $admin = User::factory()->create(['roles' => ['admin']]);
    $viewer = userWithPermissions(['complaints.view'], 'viewer');

    $client = Client::query()->create([
        'sales_id' => Sales::factory()->create()->id,
        'package_id' => Package::create(['name' => 'P', 'price' => 1, 'is_active' => true])->id,
        'name' => 'Client',
        'status' => 'active',
        'joined_at' => now(),
    ]);

    Complaint::create(['client_id' => $client->id, 'subject' => 'Lemot', 'description' => 'x', 'status' => 'open']);

    Notification::assertSentTo([$handler, $admin], NewComplaint::class);
    Notification::assertNotSentTo($viewer, NewComplaint::class);
});

test('impersonation is limited to users with no more access than the impersonator', function () {
    $support = userWithPermissions(['developer.impersonate', 'complaints.view'], 'support');
    $collector = User::factory()->create(['roles' => ['collector']]);
    $limited = userWithPermissions(['complaints.view'], 'limited');

    $this->actingAs($support)
        ->withSession(['auth.password_confirmed_at' => time()])
        ->post(route('developer.impersonate.store', $collector));

    $this->assertAuthenticatedAs($support);

    $this->actingAs($support)
        ->withSession(['auth.password_confirmed_at' => time()])
        ->post(route('developer.impersonate.store', $limited));

    $this->assertAuthenticatedAs($limited);
});
