<?php

namespace App\Http\Controllers;

use App\Models\Commission;
use App\Services\CommissionReportService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

class ReportController extends Controller
{
    public function __construct(private readonly CommissionReportService $reports) {}

    public function index(Request $request): Response
    {
        $year = (int) $request->query('year', Carbon::now()->year);
        $month = $request->query('month') ? (int) $request->query('month') : null;

        $commissionsQuery = Commission::query();
        $periodQuery = (clone $commissionsQuery)
            ->whereYear('created_at', $year)
            ->when($month, fn ($query) => $query->whereMonth('created_at', $month));

        return Inertia::render('reports/Index', [
            'selectedYear' => $year,
            'selectedMonth' => $month,
            'availableYears' => $this->reports->availableYears($commissionsQuery),
            'salesPerformance' => $this->reports->allSalesPerformance($year, $month),
            'periodTrend' => $this->reports->periodTrend($commissionsQuery, $year, $month),
            'revenueTrend' => $this->reports->revenueTrend($year, $month),
            'typeBreakdown' => [
                'first_join' => (float) (clone $periodQuery)->where('type', 'first_join')->sum('amount'),
                'monthly' => (float) (clone $periodQuery)->where('type', 'monthly')->sum('amount'),
            ],
            'potentialThisMonth' => $this->reports->estimatePotentialThisMonth(null),
        ]);
    }
}
