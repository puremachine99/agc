<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreDamageItemRequest;
use App\Http\Requests\UpdateDamageItemRequest;
use App\Models\DamageItem;
use App\Models\ExpenseCategory;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class DamageItemController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('damage-items/Index', [
            'damageItems' => DamageItem::query()
                ->withCount('workOrderItems')
                ->orderBy('name')
                ->get(['id', 'name', 'category', 'requires_modem_sn', 'expense_category', 'cost', 'is_active']),
            'expenseCategories' => ExpenseCategory::query()->where('is_active', true)->orderBy('sort_order')->get(['key', 'name', 'group']),
        ]);
    }

    public function store(StoreDamageItemRequest $request): RedirectResponse
    {
        DamageItem::create(['cost' => 0, ...$request->validated()]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Item kerusakan berhasil ditambahkan.']);

        return to_route('damage-items.index');
    }

    public function update(UpdateDamageItemRequest $request, DamageItem $damageItem): RedirectResponse
    {
        $damageItem->update($request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Item kerusakan berhasil diperbarui.']);

        return to_route('damage-items.index');
    }

    public function destroy(DamageItem $damageItem): RedirectResponse
    {
        $damageItem->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Item kerusakan berhasil dihapus.']);

        return to_route('damage-items.index');
    }
}
