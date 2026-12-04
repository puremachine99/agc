<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Models\BudgetItem;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/**
 * The monthly budget template shown on Finance → Operasional.
 */
class BudgetItemController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        BudgetItem::create($this->validated($request));

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Budget ditambahkan.']);

        return back();
    }

    /**
     * Fill the template with what was really spent per category in one month.
     * Lines already in the template only get the new amount, so their nature
     * and note stay. Per-client costs are capital, not a monthly cost.
     */
    public function fromMonth(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'year' => ['required', 'integer', 'min:2000', 'max:2100'],
            'month' => ['required', 'integer', 'between:1,12'],
            'categories' => ['required', 'array', 'min:1'],
            'categories.*' => ['string', Rule::exists('expense_categories', 'key')->whereNot('group', 'per_client')],
        ], [
            'categories.required' => 'Pilih minimal satu pengeluaran.',
        ]);

        $totals = Expense::query()
            ->whereYear('spent_at', $data['year'])
            ->whereMonth('spent_at', $data['month'])
            ->whereIn('category', $data['categories'])
            ->selectRaw('category, sum(amount) as total')
            ->groupBy('category')
            ->pluck('total', 'category');

        // New lines of the fixed categories are bills that must be paid.
        $mandatory = Schema::hasColumn('budget_items', 'is_mandatory')
            ? ExpenseCategory::query()->where('group', 'fixed')->pluck('key')
            : null;

        foreach ($totals as $category => $total) {
            $item = BudgetItem::query()->firstOrNew(['category' => $category]);
            $item->direction ??= BudgetItem::DIRECTION_MAX;
            $item->amount = round((float) $total);

            if ($mandatory !== null && ! $item->exists) {
                $item->is_mandatory = $mandatory->contains($category);
            }

            $item->save();
        }

        $period = Carbon::create($data['year'], $data['month'], 1)->translatedFormat('F Y');

        Inertia::flash('toast', ['type' => 'success', 'message' => "{$totals->count()} pos budget diisi dari pengeluaran {$period}."]);

        return back();
    }

    public function update(Request $request, BudgetItem $budgetItem): RedirectResponse
    {
        $budgetItem->update($this->validated($request, $budgetItem));

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Budget diperbarui.']);

        return back();
    }

    public function destroy(BudgetItem $budgetItem): RedirectResponse
    {
        $budgetItem->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Budget dihapus.']);

        return back();
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?BudgetItem $budgetItem = null): array
    {
        return $request->validate([
            'category' => ['required', Rule::exists('expense_categories', 'key'), Rule::unique('budget_items', 'category')->ignore($budgetItem)],
            'amount' => ['required', 'numeric', 'min:1', 'max:9999999999'],
            'direction' => ['required', Rule::in([BudgetItem::DIRECTION_MAX, BudgetItem::DIRECTION_MIN])],
            'is_mandatory' => ['sometimes', 'boolean'],
            'note' => ['nullable', 'string', 'max:255'],
        ], [
            'category.unique' => 'Kategori ini sudah ada di template budget.',
        ]);
    }
}
