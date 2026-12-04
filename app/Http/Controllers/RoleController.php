<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreRoleRequest;
use App\Http\Requests\UpdateRoleRequest;
use App\Models\Role;
use App\Models\User;
use App\Services\Authorization\PermissionCatalog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;

class RoleController extends Controller
{
    public function index(): Response
    {
        $users = User::query()->orderBy('name')->get(['id', 'name', 'roles']);

        return Inertia::render('roles/Index', [
            'roles' => Role::query()
                ->orderByDesc('is_super_admin')
                ->orderByDesc('is_system')
                ->orderBy('name')
                ->get()
                ->map(fn (Role $role): array => [
                    ...$this->roleData($role),
                    'users' => $users
                        ->filter(fn (User $user): bool => $user->hasRole($role->slug))
                        ->map(fn (User $user): array => ['id' => $user->id, 'name' => $user->name])
                        ->values(),
                ]),
            'totalPermissions' => count(PermissionCatalog::all()),
            'catalog' => PermissionCatalog::GROUPS,
        ]);
    }

    public function create(Request $request): Response
    {
        return $this->form($request, null);
    }

    public function store(StoreRoleRequest $request): RedirectResponse
    {
        $role = new Role;
        $role->fill([
            'slug' => $request->validated('slug'),
            'name' => $request->validated('name'),
            'description' => $request->validated('description'),
            'permissions' => PermissionCatalog::normalize($request->validated('permissions')),
        ])->save();

        Log::info('Role created', ['actor_id' => $request->user()->id, 'role' => $role->slug, 'permissions' => $role->permissions]);

        Inertia::flash('toast', ['type' => 'success', 'message' => "Role {$role->name} berhasil dibuat."]);

        return to_route('roles.index');
    }

    public function edit(Request $request, Role $role): Response
    {
        return $this->form($request, $role);
    }

    public function update(UpdateRoleRequest $request, Role $role): RedirectResponse
    {
        $before = $role->grantedPermissions();

        $role->update([
            'name' => $request->validated('name'),
            'description' => $request->validated('description'),
            'permissions' => $request->resolvedPermissions(),
        ]);

        Log::info('Role updated', [
            'actor_id' => $request->user()->id,
            'role' => $role->slug,
            'granted' => array_values(array_diff($role->permissions, $before)),
            'revoked' => array_values(array_diff($before, $role->permissions)),
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => "Role {$role->name} berhasil diperbarui."]);

        return to_route('roles.index');
    }

    public function destroy(Request $request, Role $role): RedirectResponse
    {
        if ($role->is_system) {
            Inertia::flash('toast', ['type' => 'error', 'message' => 'Role bawaan sistem tidak bisa dihapus.']);

            return to_route('roles.index');
        }

        $userCount = $role->users()->count();

        if ($userCount > 0) {
            Inertia::flash('toast', ['type' => 'error', 'message' => "Role {$role->name} masih dipakai {$userCount} pengguna. Pindahkan mereka ke role lain terlebih dahulu."]);

            return to_route('roles.index');
        }

        $role->delete();

        Log::info('Role deleted', ['actor_id' => $request->user()->id, 'role' => $role->slug]);

        Inertia::flash('toast', ['type' => 'success', 'message' => "Role {$role->name} berhasil dihapus."]);

        return to_route('roles.index');
    }

    private function form(Request $request, ?Role $role): Response
    {
        $actor = $request->user();

        return Inertia::render('roles/Form', [
            'role' => $role ? $this->roleData($role) : null,
            'catalog' => PermissionCatalog::GROUPS,
            'grantablePermissions' => $actor->permissions(),
            'canEdit' => $role === null
                ? $actor->can('roles.create')
                : ! $role->is_super_admin && $actor->can('roles.update'),
        ]);
    }

    /**
     * @return array{id: int, slug: string, name: string, description: ?string, is_system: bool, is_super_admin: bool, permissions: list<string>}
     */
    private function roleData(Role $role): array
    {
        return [
            'id' => $role->id,
            'slug' => $role->slug,
            'name' => $role->name,
            'description' => $role->description,
            'is_system' => $role->is_system,
            'is_super_admin' => $role->is_super_admin,
            'permissions' => $role->grantedPermissions(),
        ];
    }
}
