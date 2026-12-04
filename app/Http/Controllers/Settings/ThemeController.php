<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\ThemeUpdateRequest;
use Illuminate\Http\RedirectResponse;

class ThemeController extends Controller
{
    /**
     * Save the colour theme the signed-in user picked for their profile.
     */
    public function update(ThemeUpdateRequest $request): RedirectResponse
    {
        $request->user()->update(['theme' => $request->validated('theme')]);

        return back();
    }
}
