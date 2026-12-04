<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

class EnsureTwoFactorForRoles
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $requiredRoles = config('auth.require_two_factor_roles', []);

        $mustEnrol = $user
            && ! $user->hasEnabledTwoFactorAuthentication()
            && collect($requiredRoles)->contains(fn (string $role) => $user->hasRole($role));

        if ($mustEnrol) {
            Inertia::flash('toast', [
                'type' => 'error',
                'message' => 'Akun Anda wajib mengaktifkan autentikasi dua faktor (2FA) sebelum melanjutkan.',
            ]);

            return to_route('security.edit');
        }

        return $next($request);
    }
}
