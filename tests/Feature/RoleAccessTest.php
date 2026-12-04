<?php

use App\Models\User;

dataset('role_gated_routes', [
    'sales.index' => ['sales.index', 'admin'],
    'clients.index' => ['clients.index', 'admin'],
    'sales.clients.index' => ['sales.clients.index', 'sales'],
    'packages.index' => ['packages.index', 'sales'],
    'users.index' => ['users.index', 'admin'],
    'teknisi.index' => ['teknisi.index', 'teknisi'],
    'teknisi.work-orders.index' => ['teknisi.work-orders.index', 'teknisi'],
    'teknisi.clients.index' => ['teknisi.clients.index', 'admin'],
    'billing.invoices' => ['billing.invoices', 'admin'],
    'billing.payments' => ['billing.payments', 'admin'],
    'finance.dashboard' => ['finance.dashboard', 'admin'],
    'finance.operasional' => ['finance.operasional', 'admin'],
    'network.olts.index' => ['network.olts.index', 'admin'],
    'network.topology' => ['network.topology', 'admin'],
]);

test('a role without the required permission is forbidden', function (string $routeName, string $allowedRole) {
    $wrongRole = collect(['admin', 'sales', 'teknisi', 'collector'])
        ->first(fn ($role) => $role !== $allowedRole && $role !== 'admin');

    $this->actingAs(User::factory()->create(['roles' => [$wrongRole]]))
        ->get(route($routeName))
        ->assertForbidden()
        ->assertInertia(fn ($page) => $page->component('Error')->where('status', 403));
})->with('role_gated_routes');

test('the role that owns a page can access it', function (string $routeName, string $allowedRole) {
    $this->actingAs(User::factory()->create(['roles' => [$allowedRole]]))
        ->get(route($routeName))
        ->assertOk();
})->with('role_gated_routes');

test('admin can access every role-gated page regardless of its own roles list', function (string $routeName) {
    $this->actingAs(User::factory()->create(['roles' => ['admin']]))
        ->get(route($routeName))
        ->assertOk();
})->with('role_gated_routes');

test('the dashboard is open to every role, the report needs its permission', function () {
    foreach (['sales', 'teknisi', 'collector'] as $role) {
        $this->actingAs(User::factory()->create(['roles' => [$role]]))
            ->get(route('dashboard'))
            ->assertOk();

        $this->actingAs(User::factory()->create(['roles' => [$role]]))
            ->get(route('reports.index'))
            ->assertForbidden();
    }
});

test('the collector page is open to every role except the field teknisi', function () {
    $this->actingAs(User::factory()->create(['roles' => ['teknisi']]))
        ->get(route('collector.index'))
        ->assertForbidden();

    foreach (['admin', 'sales', 'collector'] as $role) {
        $this->actingAs(User::factory()->create(['roles' => [$role]]))
            ->get(route('collector.index'))
            ->assertOk();
    }
});

test('a user with multiple roles can access every one of their granted pages', function () {
    $user = User::factory()->create(['roles' => ['sales', 'teknisi']]);

    $this->actingAs($user)->get(route('sales.commission-rules'))->assertOk();
    $this->actingAs($user)->get(route('teknisi.index'))->assertOk();
    $this->actingAs($user)->get(route('sales.index'))->assertForbidden();
    $this->actingAs($user)->get(route('billing.payments'))->assertForbidden();
});
