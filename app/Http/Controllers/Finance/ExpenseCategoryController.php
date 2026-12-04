<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Models\ExpenseCategory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/**
 * The admin's own expense categories. A category is never deleted, only
 * switched off, so old expenses keep their name.
 */
class ExpenseCategoryController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('expense_categories', 'name')],
            'group' => ['required', Rule::in(array_keys(ExpenseCategory::GROUPS))],
        ]);

        ExpenseCategory::create([
            ...$data,
            'key' => $this->uniqueKey($data['name']),
            'sort_order' => (int) ExpenseCategory::query()->max('sort_order') + 1,
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => "Kategori {$data['name']} ditambahkan."]);

        return back();
    }

    public function update(Request $request, ExpenseCategory $expenseCategory): RedirectResponse
    {
        $expenseCategory->update($request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('expense_categories', 'name')->ignore($expenseCategory)],
            'group' => ['required', Rule::in(array_keys(ExpenseCategory::GROUPS))],
            'is_active' => ['required', 'boolean'],
        ]));

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Kategori diperbarui.']);

        return back();
    }

    private function uniqueKey(string $name): string
    {
        $base = Str::of($name)->slug('_')->limit(40, '')->toString() ?: 'kategori';
        $key = $base;
        $suffix = 2;

        while (ExpenseCategory::query()->where('key', $key)->exists()) {
            $key = "{$base}_{$suffix}";
            $suffix++;
        }

        return $key;
    }
}
