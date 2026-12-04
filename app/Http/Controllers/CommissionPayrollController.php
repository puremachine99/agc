<?php

namespace App\Http\Controllers;

use App\Http\Requests\PayCommissionPayrollRequest;
use App\Models\CommissionPayout;
use App\Models\Sales;
use App\Services\CommissionPayrollService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Monthly commission payroll: who is owed what, the transfer file for the
 * bank, and marking a sales' commissions as transferred.
 */
class CommissionPayrollController extends Controller
{
    public function __construct(private readonly CommissionPayrollService $payroll) {}

    public function index(Request $request): Response
    {
        [$year, $month] = $this->period($request);

        $earliestYear = CommissionPayout::query()->min('period_year') ?? Carbon::now()->year;

        return Inertia::render('sales/Payroll', [
            'selectedYear' => $year,
            'selectedMonth' => $month,
            'periodLabel' => $this->payroll->periodLabel($year, $month),
            'availableYears' => range(Carbon::now()->year, min((int) $earliestYear, Carbon::now()->year - 1)),
            'isFuturePeriod' => Carbon::create($year, $month, 1)->isAfter(Carbon::now()->startOfMonth()),
            'rows' => $this->payroll->summary($year, $month),
            'history' => $this->payroll->historySummary($year, $month),
            'payouts' => CommissionPayout::query()
                ->where('period_year', $year)
                ->where('period_month', $month)
                ->with(['sales:id,name', 'paidBy:id,name'])
                ->latest('paid_at')
                ->get(),
        ]);
    }

    /**
     * Transfer list for the bank's bulk-payment (payroll) upload: one line
     * per sales still owed money for the period who has a bank account.
     */
    public function export(Request $request): StreamedResponse
    {
        [$year, $month] = $this->period($request);

        $periodLabel = $this->payroll->periodLabel($year, $month);
        $rows = $this->payroll->summary($year, $month)
            ->filter(fn (array $row): bool => $row['outstanding'] > 0 && $row['has_bank_account'])
            ->values();

        $filename = sprintf('payroll-komisi-%04d-%02d.csv', $year, $month);

        return response()->streamDownload(function () use ($rows, $periodLabel): void {
            $handle = fopen('php://output', 'w');

            fputcsv($handle, ['No', 'Nama Penerima', 'Bank', 'No Rekening', 'Nominal', 'Keterangan']);

            foreach ($rows as $index => $row) {
                fputcsv($handle, [
                    $index + 1,
                    $row['bank_account_name'],
                    $row['bank_name'],
                    $row['bank_account_number'],
                    (int) round($row['outstanding']),
                    "Komisi {$periodLabel} - {$row['name']}",
                ]);
            }

            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function pay(PayCommissionPayrollRequest $request): RedirectResponse
    {
        $year = (int) $request->validated('year');
        $month = (int) $request->validated('month');

        $paidCount = 0;
        $paidTotal = 0.0;

        foreach (Sales::query()->whereKey($request->validated('sales_ids'))->get() as $sales) {
            $payout = $this->payroll->pay($sales, $year, $month, $request->user(), $request->validated('reference'));

            if ($payout) {
                $paidCount++;
                $paidTotal += $payout->amount;
            }
        }

        $message = $paidCount > 0
            ? sprintf('Komisi %d sales sebesar Rp%s ditandai sudah ditransfer.', $paidCount, number_format($paidTotal, 0, ',', '.'))
            : 'Tidak ada komisi yang perlu dibayar untuk sales yang dipilih.';

        Inertia::flash('toast', ['type' => $paidCount > 0 ? 'success' : 'info', 'message' => $message]);

        return to_route('sales.payroll', ['year' => $year, 'month' => $month]);
    }

    /**
     * Mark the selected sales' imported-history commissions as already paid
     * outside the app (before the company moved to this system).
     */
    public function settleHistory(PayCommissionPayrollRequest $request): RedirectResponse
    {
        $year = (int) $request->validated('year');
        $month = (int) $request->validated('month');

        $settledCount = 0;
        $settledTotal = 0.0;

        foreach (Sales::query()->whereKey($request->validated('sales_ids'))->get() as $sales) {
            $payout = $this->payroll->settleHistoryExternally($sales, $year, $month, $request->user(), $request->validated('reference'));

            if ($payout) {
                $settledCount++;
                $settledTotal += $payout->amount;
            }
        }

        $message = $settledCount > 0
            ? sprintf('Komisi data lama %d sales sebesar Rp%s ditandai sudah dibayar di luar aplikasi.', $settledCount, number_format($settledTotal, 0, ',', '.'))
            : 'Tidak ada komisi data lama yang belum dibayar untuk sales yang dipilih.';

        Inertia::flash('toast', ['type' => $settledCount > 0 ? 'success' : 'info', 'message' => $message]);

        return to_route('sales.payroll', ['year' => $year, 'month' => $month]);
    }

    /**
     * Period from the query string, defaulting to the current month.
     *
     * @return array{0: int, 1: int}
     */
    private function period(Request $request): array
    {
        $now = Carbon::now();

        $year = (int) $request->query('year', (string) $now->year);
        $month = (int) $request->query('month', (string) $now->month);

        if ($year < 2000 || $year > 2100) {
            $year = $now->year;
        }

        if ($month < 1 || $month > 12) {
            $month = $now->month;
        }

        return [$year, $month];
    }
}
