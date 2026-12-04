<?php

namespace App\Http\Controllers\Developer;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;

class ImpersonationController extends Controller
{
    public const SESSION_KEY = 'impersonator_id';

    public function index(Request $request): Response
    {
        return Inertia::render('developer/Impersonate', [
            'users' => User::query()
                ->orderBy('name')
                ->get(['id', 'name', 'email', 'phone', 'roles'])
                ->map(fn (User $user) => [
                    ...$user->only(['id', 'name', 'email', 'phone', 'roles']),
                    'can_impersonate' => $this->canBeImpersonated($user, $request->user()),
                ]),
        ]);
    }

    public function store(Request $request, User $user): RedirectResponse
    {
        $admin = $request->user();

        if ($request->session()->has(self::SESSION_KEY) || ! $this->canBeImpersonated($user, $admin)) {
            Inertia::flash('toast', ['type' => 'error', 'message' => 'User ini tidak bisa di-impersonate.']);

            return to_route('developer.impersonate.index');
        }

        Log::info('Impersonation started', ['admin_id' => $admin->id, 'user_id' => $user->id]);

        $request->session()->forget('auth.password_confirmed_at');
        $request->session()->put(self::SESSION_KEY, $admin->id);
        Auth::guard('web')->login($user);

        Inertia::flash('toast', ['type' => 'success', 'message' => "Sekarang login sebagai {$user->name}."]);

        return to_route('dashboard');
    }

    public function destroy(Request $request): RedirectResponse
    {
        $impersonatorId = $request->session()->pull(self::SESSION_KEY);
        $admin = $impersonatorId ? User::find($impersonatorId) : null;

        if (! $admin || ! $admin->can('developer.impersonate')) {
            return to_route('dashboard');
        }

        Log::info('Impersonation stopped', ['admin_id' => $admin->id, 'user_id' => $request->user()?->id]);

        $request->session()->forget('auth.password_confirmed_at');
        Auth::guard('web')->login($admin);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Kembali ke akun admin.']);

        return to_route('developer.impersonate.index');
    }

    /**
     * Super admins can't be impersonated — it would let one admin act with
     * another admin's identity and gains nothing in access. Nobody can
     * impersonate a user with more access than their own either.
     */
    private function canBeImpersonated(User $target, User $admin): bool
    {
        return $target->isNot($admin)
            && ! $target->isSuperAdmin()
            && array_diff($target->permissions(), $admin->permissions()) === [];
    }
}
