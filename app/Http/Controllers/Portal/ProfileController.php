<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Http\Requests\Portal\PasswordUpdateRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

class ProfileController extends Controller
{
    public function edit(): Response
    {
        $client = Auth::guard('client')->user();

        return Inertia::render('portal/Profile', [
            'client' => $client->only(['id', 'name', 'phone', 'email']),
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
        ]);
    }

    public function updatePassword(PasswordUpdateRequest $request): RedirectResponse
    {
        Auth::guard('client')->user()->update([
            'password' => $request->validated('password'),
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Password berhasil diubah.']);

        return back();
    }
}
