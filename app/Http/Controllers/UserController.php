<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreUserRequest;
use App\Http\Requests\UpdateUserRequest;
use App\Models\Role;
use App\Models\Sales;
use App\Models\Teknisi;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class UserController extends Controller
{
    public function index(Request $request): Response
    {
        $actor = $request->user();
        $roles = Role::query()->orderByDesc('is_super_admin')->orderByDesc('is_system')->orderBy('name')->get();

        return Inertia::render('users/Index', [
            'users' => User::query()
                ->with(['sales:id,user_id,status', 'teknisi:id,user_id,type'])
                ->orderBy('name')
                ->get(['id', 'name', 'email', 'phone', 'roles', 'uses_admin_account', 'created_at'])
                ->map(fn (User $user): array => [
                    ...$user->toArray(),
                    'can_manage' => $actor->canManageUser($user),
                ]),
            'roleOptions' => $roles->map(fn (Role $role): array => [
                'slug' => $role->slug,
                'name' => $role->name,
                'description' => $role->description,
                'is_super_admin' => $role->is_super_admin,
                'assignable' => $actor->canAssignRole($role),
            ]),
        ]);
    }

    public function store(StoreUserRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $teknisiType = $data['teknisi_type'] ?? null;
        unset($data['teknisi_type']);

        $user = User::create($data);

        $this->syncRoleRecord($user, $teknisiType);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'User berhasil ditambahkan.']);

        return to_route('users.index');
    }

    public function update(UpdateUserRequest $request, User $user): RedirectResponse
    {
        $data = $request->validated();
        $teknisiType = $data['teknisi_type'] ?? null;
        unset($data['teknisi_type']);

        if (empty($data['password'])) {
            unset($data['password']);
        }

        $user->update($data);

        $this->syncRoleRecord($user, $teknisiType);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'User berhasil diperbarui.']);

        return to_route('users.index');
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        abort_unless($request->user()->canManageUser($user), 403, 'Hanya admin penuh yang bisa menghapus akun admin.');

        if ($user->is($request->user())) {
            Inertia::flash('toast', ['type' => 'error', 'message' => 'Anda tidak bisa menghapus akun Anda sendiri.']);

            return to_route('users.index');
        }

        if ($user->hasRole(Role::SUPER_ADMIN) && User::superAdminCount() <= 1) {
            Inertia::flash('toast', ['type' => 'error', 'message' => 'Admin terakhir tidak bisa dihapus.']);

            return to_route('users.index');
        }

        if ($user->sales && $user->sales->clients()->exists()) {
            Inertia::flash('toast', ['type' => 'error', 'message' => 'User tidak bisa dihapus karena masih memiliki client sebagai sales.']);

            return to_route('users.index');
        }

        $user->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'User berhasil dihapus.']);

        return to_route('users.index');
    }

    private function syncRoleRecord(User $user, ?string $teknisiType): void
    {
        if ($user->isSalesPerson()) {
            Sales::query()->updateOrCreate(
                ['user_id' => $user->id],
                ['name' => $user->name, 'phone' => $user->phone, 'status' => 'active'],
            )->syncUserRole();
        } elseif ($user->sales) {
            $user->sales->update(['status' => 'inactive']);
        }

        if ($user->hasRole('teknisi')) {
            Teknisi::query()->updateOrCreate(
                ['user_id' => $user->id],
                ['name' => $user->name, 'phone' => $user->phone, 'type' => $teknisiType],
            );
        }
    }
}
