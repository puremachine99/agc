<?php

use App\Models\Role;
use App\Models\User;
use App\Services\Authorization\PermissionCatalog;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * A non-super user who manages roles and users, with a few extra permissions
 * they are allowed to hand out.
 */
function roleManager(): User
{
    Role::factory()->withPermissions([
        'roles.view', 'roles.create', 'roles.update', 'roles.delete',
        'users.view', 'users.create', 'users.update', 'users.delete',
        'invoices.view', 'payments.view', 'collector.view', 'collector.recap', 'collector.collect_cash', 'collector.submit_deposits', 'collector.request_cancellation', 'complaints.view',
    ])->create(['slug' => 'manager', 'name' => 'Manager']);

    return User::factory()->create(['roles' => ['manager']]);
}

test('the built-in roles are created with their default access', function () {
    expect(Role::query()->orderBy('id')->pluck('slug')->all())->toBe(['admin', 'sales', 'teknisi', 'collector', 'sales_referral']);

    $collector = Role::query()->where('slug', 'collector')->sole();

    expect($collector->is_system)->toBeTrue()
        ->and($collector->grantedPermissions())->toBe(['complaints.view', 'collector.view', 'collector.recap', 'collector.collect_cash', 'collector.submit_deposits', 'collector.request_cancellation'])
        ->and(Role::query()->where('slug', 'admin')->sole()->is_super_admin)->toBeTrue();
});

test('the role index lists roles with their users and the catalog', function () {
    $admin = User::factory()->create(['roles' => ['admin'], 'name' => 'Ani']);
    User::factory()->create(['roles' => ['sales', 'teknisi'], 'name' => 'Budi']);

    $this->actingAs($admin)
        ->get(route('roles.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('roles/Index')
            ->has('roles', 5)
            ->where('roles.0.slug', 'admin')
            ->where('roles.0.users.0.name', 'Ani')
            ->where('roles.0.permissions', PermissionCatalog::all())
            ->where('totalPermissions', count(PermissionCatalog::all()))
            ->has('catalog', count(PermissionCatalog::GROUPS)),
        );
});

test('users without roles.view cannot open role management', function () {
    $this->actingAs(User::factory()->create(['roles' => ['sales']]))
        ->get(route('roles.index'))
        ->assertForbidden();
});

test('the role form receives the catalog and what the user may grant', function () {
    $manager = roleManager();

    $this->actingAs($manager)
        ->get(route('roles.create'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('roles/Form')
            ->where('role', null)
            ->where('canEdit', true)
            ->where('grantablePermissions', $manager->permissions()),
        );
});

test('an admin can create a role; its slug comes from the name and view permissions are added', function () {
    $this->actingAs(User::factory()->create(['roles' => ['admin']]))
        ->post(route('roles.store'), [
            'name' => 'Kasir Kantor',
            'description' => 'Menerima pembayaran di kantor',
            'permissions' => ['collector.collect_cash', 'payments.view', 'not.a.permission'],
        ])
        ->assertSessionHasErrors(['permissions.2']);

    $this->post(route('roles.store'), [
        'name' => 'Kasir Kantor',
        'description' => 'Menerima pembayaran di kantor',
        'permissions' => ['collector.collect_cash', 'payments.view'],
    ])->assertRedirect(route('roles.index'));

    $role = Role::query()->where('slug', 'kasir_kantor')->sole();

    expect($role->name)->toBe('Kasir Kantor')
        ->and($role->is_system)->toBeFalse()
        ->and($role->is_super_admin)->toBeFalse()
        ->and($role->permissions)->toBe(['collector.view', 'collector.collect_cash', 'payments.view']);
});

test('role names must be unique', function () {
    $this->actingAs(User::factory()->create(['roles' => ['admin']]))
        ->post(route('roles.store'), ['name' => 'Sales', 'permissions' => []])
        ->assertSessionHasErrors(['name']);
});

test('a user cannot create a role with access they do not have', function () {
    $this->actingAs(roleManager())
        ->post(route('roles.store'), ['name' => 'Keuangan', 'permissions' => ['invoices.view', 'finance.view']])
        ->assertSessionHasErrors(['permissions']);

    expect(Role::query()->where('name', 'Keuangan')->exists())->toBeFalse();

    $this->post(route('roles.store'), ['name' => 'Keuangan', 'permissions' => ['invoices.view']])
        ->assertSessionHasNoErrors();
});

test('editing a role keeps permissions the editor does not hold and applies the rest', function () {
    $role = Role::factory()->withPermissions(['finance.view', 'invoices.view'])->create();

    $this->actingAs(roleManager())
        ->put(route('roles.update', $role), [
            'name' => 'Tim Billing',
            'permissions' => ['payments.view'],
        ])
        ->assertRedirect(route('roles.index'));

    $role->refresh();

    expect($role->name)->toBe('Tim Billing')
        ->and($role->permissions)->toBe(['payments.view', 'finance.view']);
});

test('built-in roles can have their permissions edited', function () {
    $collector = Role::query()->where('slug', 'collector')->sole();

    $this->actingAs(User::factory()->create(['roles' => ['admin']]))
        ->put(route('roles.update', $collector), [
            'name' => 'Collector',
            'permissions' => ['collector.view'],
        ])
        ->assertRedirect(route('roles.index'));

    expect($collector->fresh()->permissions)->toBe(['collector.view'])
        ->and($collector->fresh()->slug)->toBe('collector');
});

test('the admin role cannot be edited', function () {
    $admin = Role::query()->where('slug', 'admin')->sole();

    $this->actingAs(User::factory()->create(['roles' => ['admin']]))
        ->put(route('roles.update', $admin), ['name' => 'Bukan Admin', 'permissions' => []])
        ->assertForbidden();

    expect($admin->fresh()->name)->toBe('Admin');
});

test('built-in roles and roles still in use cannot be deleted', function () {
    $this->actingAs(User::factory()->create(['roles' => ['admin']]));

    $this->delete(route('roles.destroy', Role::query()->where('slug', 'collector')->sole()));
    expect(Role::query()->where('slug', 'collector')->exists())->toBeTrue();

    $inUse = Role::factory()->create(['slug' => 'kasir']);
    User::factory()->create(['roles' => ['kasir']]);
    $this->delete(route('roles.destroy', $inUse));
    expect($inUse->fresh())->not->toBeNull();

    $unused = Role::factory()->create();
    $this->delete(route('roles.destroy', $unused))->assertRedirect(route('roles.index'));
    expect($unused->fresh())->toBeNull();
});

test('each role management action needs its own permission', function () {
    Role::factory()->withPermissions(['roles.view'])->create(['slug' => 'auditor']);
    $auditor = User::factory()->create(['roles' => ['auditor']]);
    $role = Role::factory()->create();

    $this->actingAs($auditor)->get(route('roles.index'))->assertOk();
    $this->actingAs($auditor)
        ->get(route('roles.edit', $role))
        ->assertInertia(fn (Assert $page) => $page->where('canEdit', false));
    $this->actingAs($auditor)->get(route('roles.create'))->assertForbidden();
    $this->actingAs($auditor)->put(route('roles.update', $role), ['name' => 'X', 'permissions' => []])->assertForbidden();
    $this->actingAs($auditor)->delete(route('roles.destroy', $role))->assertForbidden();
});

test('users can be given custom roles', function () {
    Role::factory()->create(['slug' => 'kasir', 'name' => 'Kasir']);

    $this->actingAs(User::factory()->create(['roles' => ['admin']]))
        ->post(route('users.store'), [
            'name' => 'Kasir Satu',
            'email' => 'kasir@stbnet.test',
            'password' => 'password123',
            'roles' => ['kasir'],
        ])
        ->assertSessionHasNoErrors();

    expect(User::query()->where('email', 'kasir@stbnet.test')->sole()->roles)->toBe(['kasir']);
});

test('assigning an unknown role is rejected', function () {
    $this->actingAs(User::factory()->create(['roles' => ['admin']]))
        ->post(route('users.store'), [
            'name' => 'X',
            'email' => 'x@stbnet.test',
            'password' => 'password123',
            'roles' => ['ghost'],
        ])
        ->assertSessionHasErrors(['roles']);
});

test('the user page lists which roles the viewer may assign', function () {
    $this->actingAs(roleManager())
        ->get(route('users.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('roleOptions.0.slug', 'admin')
            ->where('roleOptions.0.assignable', false)
            ->where('roleOptions', fn ($options) => collect($options)->firstWhere('slug', 'collector')['assignable'] === true
                && collect($options)->firstWhere('slug', 'sales')['assignable'] === false),
        );
});

test('a user cannot hand out a role with more access than their own', function () {
    $manager = roleManager();

    $payload = fn (array $roles): array => [
        'name' => 'Baru',
        'email' => 'baru'.count($roles).implode('', $roles).'@stbnet.test',
        'password' => 'password123',
        'roles' => $roles,
        'teknisi_type' => 'maintenance',
    ];

    $this->actingAs($manager)->post(route('users.store'), $payload(['admin']))->assertSessionHasErrors(['roles']);
    $this->actingAs($manager)->post(route('users.store'), $payload(['sales']))->assertSessionHasErrors(['roles']);
    $this->actingAs($manager)->post(route('users.store'), $payload(['collector']))->assertSessionHasNoErrors();
});

test('roles the editor cannot assign are kept when editing a user', function () {
    $salesUser = User::factory()->create(['roles' => ['sales']]);

    $this->actingAs(roleManager())
        ->put(route('users.update', $salesUser), [
            'name' => 'Nama Baru',
            'email' => $salesUser->email,
            'roles' => ['sales', 'collector'],
        ])
        ->assertSessionHasNoErrors();

    expect($salesUser->fresh()->roles)->toBe(['sales', 'collector']);

    $this->put(route('users.update', $salesUser), [
        'name' => 'Nama Baru',
        'email' => $salesUser->email,
        'roles' => ['collector'],
    ])->assertSessionHasErrors(['roles']);
});

test('only a super admin can edit or delete a super admin', function () {
    $admin = User::factory()->create(['roles' => ['admin']]);
    User::factory()->create(['roles' => ['admin']]);
    $manager = roleManager();

    $this->actingAs($manager)
        ->put(route('users.update', $admin), ['name' => 'Diambil Alih', 'email' => $admin->email, 'roles' => ['admin'], 'password' => 'hijacked123'])
        ->assertForbidden();

    $this->actingAs($manager)->delete(route('users.destroy', $admin))->assertForbidden();

    expect($admin->fresh()->name)->not->toBe('Diambil Alih');
});

test('the last admin keeps the admin role and cannot be deleted', function () {
    $admin = User::factory()->create(['roles' => ['admin']]);
    $otherAdmin = User::factory()->create(['roles' => ['admin']]);

    $this->actingAs($admin)->delete(route('users.destroy', $otherAdmin));
    expect($otherAdmin->fresh())->toBeNull();

    $this->actingAs($admin)
        ->put(route('users.update', $admin), ['name' => $admin->name, 'email' => $admin->email, 'roles' => ['collector']])
        ->assertSessionHasErrors(['roles']);

    expect($admin->fresh()->roles)->toBe(['admin']);
});

test('users cannot delete their own account from user management', function () {
    $admin = User::factory()->create(['roles' => ['admin']]);
    User::factory()->create(['roles' => ['admin']]);

    $this->actingAs($admin)->delete(route('users.destroy', $admin))->assertRedirect(route('users.index'));

    expect($admin->fresh())->not->toBeNull();
});
