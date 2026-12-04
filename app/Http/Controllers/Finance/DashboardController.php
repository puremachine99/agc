<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\Payment;
use App\Services\FinanceSummaryService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __construct(private readonly FinanceSummaryService $finance) {}

    public function index(Request $request): Response
    {
        $now = Carbon::now();
        $year = (int) $request->query('year', (string) $now->year);
        $month = (int) $request->query('month');
        $month = $month >= 1 && $month <= 12 ? $month : null;

        // A single month compares with the month before it, a whole year
        // with the year before it.
        if ($month) {
            $from = Carbon::create($year, $month, 1)->startOfMonth();
            $to = $from->copy()->endOfMonth();
            $previousFrom = $from->copy()->subMonthNoOverflow()->startOfMonth();
            $previousTo = $previousFrom->copy()->endOfMonth();
        } else {
            $from = Carbon::create($year, 1, 1)->startOfYear();
            $to = $from->copy()->endOfYear();
            $previousFrom = $from->copy()->subYear();
            $previousTo = $previousFrom->copy()->endOfYear();
        }

        return Inertia::render('finance/Dashboard', [
            'selectedYear' => $year,
            'selectedMonth' => $month,
            'availableYears' => $this->availableYears($year),
            'period' => [
                'label' => $month ? $from->translatedFormat('F Y') : (string) $year,
                'previous_label' => $month ? $previousFrom->translatedFormat('F Y') : (string) ($year - 1),
            ],
            'totals' => $this->finance->totals($from, $to),
            'previousTotals' => $this->finance->totals($previousFrom, $previousTo),
            'monthly' => $this->finance->monthly($year),
            'incomeByMethod' => $this->finance->incomeByMethod($from, $to),
            'costBreakdown' => $this->finance->costBreakdown($from, $to),
            'position' => $this->finance->position(),
            'collectorDeposits' => $this->finance->collectorDeposits($from, $to),
            'aging' => $this->finance->receivableAging(),
            'topArrears' => $this->finance->topArrears(),
            'recentTransactions' => $this->finance->recentTransactions($from, $to),
        ]);
    }

    /**
     * Every year that has money activity, newest first, always including
     * this year and the selected one.
     *
     * @return list<int>
     */
    private function availableYears(int $selectedYear): array
    {
        $now = Carbon::now();

        $earliest = collect([
            Payment::query()->min('paid_at'),
            Expense::query()->min('spent_at'),
            Invoice::query()->min('period_year') ? Invoice::query()->min('period_year').'-01-01' : null,
        ])
            ->filter()
            ->map(fn (string $date): int => Carbon::parse($date)->year)
            ->push($now->year, $selectedYear)
            ->min();

        $latest = max($now->year, $selectedYear, (int) Invoice::query()->max('period_year'));

        return range($latest, $earliest);
    }
}
