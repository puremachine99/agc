<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Http\Requests\Finance\StoreExpenseRequest;
use App\Http\Requests\Finance\UpdateExpenseRequest;
use App\Models\BudgetItem;
use App\Models\Client;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

class ExpenseController extends Controller
{
    public function index(Request $request): Response
    {
        $now = Carbon::now();
        $year = (int) $request->query('year', $now->year);
        $month = (int) $request->query('month', $now->month);
        $month = $month >= 1 && $month <= 12 ? $month : 0;

        $expenses = Expense::query()
            ->with(['creator:id,name', 'client:id,name'])
            ->whereYear('spent_at', $year)
            ->when($month > 0, fn ($query) => $query->whereMonth('spent_at', $month))
            ->orderByDesc('spent_at')
            ->orderByDesc('id')
            ->get();

        $categories = ExpenseCategory::query()->orderBy('sort_order')->orderBy('name')->get(['id', 'key', 'name', 'group', 'is_active']);

        $earliest = Expense::query()->min('spent_at');
        $earliestYear = $earliest ? Carbon::parse($earliest)->year : $now->year;

        return Inertia::render('finance/Operasional', [
            'selectedYear' => $year,
            'selectedMonth' => $month,
            'availableYears' => range($now->year, min($earliestYear, $year)),
            'categories' => $categories->pluck('name', 'key'),
            'categoryOptions' => $categories->values(),
            'clientOptions' => fn () => Client::query()->orderBy('name')->get(['id', 'name']),
            'expenses' => $expenses,
            'budget' => $this->budgetComparison($year, $month, $expenses, $categories->pluck('name', 'key')),
            'categoryTotals' => $categories->pluck('name', 'key')
                ->map(fn (string $label, string $key) => [
                    'category' => $key,
                    'label' => $label,
                    'total' => (float) $expenses->where('category', $key)->sum('amount'),
                ])
                ->filter(fn (array $row) => $row['total'] > 0)
                ->sortByDesc('total')
                ->values(),
        ]);
    }

    /**
     * The budget template against the real expenses of one month. Null until
     * the table exists; no actuals are compared for a whole-year view.
     *
     * @param  Collection<int, Expense>  $expenses  the selected period's expenses
     * @param  Collection<string, string>  $labels  category names by key
     * @return array{items: list<array<string, mixed>>, unbudgeted: list<array<string, mixed>>}|null
     */
    private function budgetComparison(int $year, int $month, Collection $expenses, Collection $labels): ?array
    {
        if (! Schema::hasTable('budget_items')) {
            return null;
        }

        $actuals = $expenses->groupBy('category')->map(fn (Collection $group): float => (float) $group->sum('amount'));
        $items = BudgetItem::query()->orderByDesc('amount')->get();
        // Bills of a month that has not started are not late yet.
        $isFuture = $month > 0 && Carbon::create($year, $month, 1)->isFuture();

        return [
            'items' => $items->map(function (BudgetItem $item) use ($month, $actuals, $labels, $isFuture): array {
                $actual = $month > 0 ? (float) ($actuals[$item->category] ?? 0) : null;
                $status = $actual === null ? null : $item->statusFor($actual);
                $status = $status === 'unpaid' && $isFuture ? 'upcoming' : $status;

                return [
                    'id' => $item->id,
                    'category' => $item->category,
                    'label' => $labels[$item->category] ?? $item->category,
                    'amount' => $item->amount,
                    'direction' => $item->direction,
                    'is_mandatory' => (bool) $item->is_mandatory,
                    'note' => $item->note,
                    'actual' => $actual,
                    'status' => $status,
                    // Read by the frontend build that predates `status`.
                    'healthy' => $status === null ? null : ! in_array($status, ['over', 'under'], true),
                ];
            })->values()->all(),
            'unbudgeted' => $month > 0
                ? $actuals->except($items->pluck('category')->all())
                    ->map(fn (float $total, string $key): array => ['category' => $key, 'label' => $labels[$key] ?? $key, 'actual' => $total])
                    ->sortByDesc('actual')
                    ->values()
                    ->all()
                : [],
        ];
    }

    public function store(StoreExpenseRequest $request): RedirectResponse
    {
        $data = $request->safe()->except('receipt');

        Expense::create([
            ...$data,
            'receipt_link' => $this->uploadReceipt($request->file('receipt')),
            'created_by' => $request->user()->id,
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Pengeluaran berhasil dicatat.']);

        return $this->redirectToMonthOf($data['spent_at']);
    }

    public function update(UpdateExpenseRequest $request, Expense $expense): RedirectResponse
    {
        $data = $request->safe()->except(['receipt', 'remove_receipt']);

        if ($request->hasFile('receipt')) {
            $data['receipt_link'] = $this->uploadReceipt($request->file('receipt'));
        } elseif ($request->boolean('remove_receipt')) {
            $data['receipt_link'] = null;
        }

        $expense->update($data);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Pengeluaran berhasil diperbarui.']);

        return $this->redirectToMonthOf($data['spent_at']);
    }

    /**
     * Fill the chosen month with last month's recurring expenses (same day,
     * clamped to the month's length). Ones already copied are skipped.
     */
    public function copyRecurring(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'year' => ['required', 'integer', 'min:2000', 'max:2100'],
            'month' => ['required', 'integer', 'between:1,12'],
        ]);

        $target = Carbon::create($data['year'], $data['month'], 1);
        $previous = $target->copy()->subMonthNoOverflow();

        $sources = Expense::query()
            ->where('is_recurring', true)
            ->whereYear('spent_at', $previous->year)
            ->whereMonth('spent_at', $previous->month)
            ->get();

        $alreadyCopied = Expense::query()
            ->whereIn('recurring_source_id', $sources->modelKeys())
            ->whereYear('spent_at', $target->year)
            ->whereMonth('spent_at', $target->month)
            ->pluck('recurring_source_id')
            ->all();

        $copied = 0;

        foreach ($sources as $source) {
            if (in_array($source->id, $alreadyCopied, true)) {
                continue;
            }

            Expense::create([
                'spent_at' => $target->copy()->day(min($source->spent_at->day, $target->daysInMonth))->toDateString(),
                'category' => $source->category,
                'client_id' => $source->client_id,
                'amount' => $source->amount,
                'description' => $source->description,
                'is_recurring' => true,
                'recurring_source_id' => $source->id,
                'created_by' => $request->user()->id,
            ]);

            $copied++;
        }

        Inertia::flash('toast', $copied > 0
            ? ['type' => 'success', 'message' => "{$copied} pengeluaran rutin bulan lalu disalin ke bulan ini."]
            : ['type' => 'info', 'message' => 'Tidak ada pengeluaran rutin bulan lalu yang perlu disalin.']);

        return $this->redirectToMonthOf($target);
    }

    public function destroy(Expense $expense): RedirectResponse
    {
        $expense->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Pengeluaran berhasil dihapus.']);

        return $this->redirectToMonthOf($expense->spent_at);
    }

    private function uploadReceipt(?UploadedFile $receipt): ?string
    {
        if (! $receipt) {
            return null;
        }

        $path = Storage::disk('google')->putFile('expenses', $receipt);

        return Storage::disk('google')->url($path);
    }

    private function redirectToMonthOf(Carbon|string $date): RedirectResponse
    {
        $date = Carbon::parse($date);

        return to_route('finance.operasional', ['year' => $date->year, 'month' => $date->month]);
    }
}
