<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\Complaint;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\CommissionReportService;
use App\Services\DashboardOverviewService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    private const CACHE_SECONDS = 60;

    public function __construct(
        private readonly CommissionReportService $reports,
        private readonly DashboardOverviewService $overview,
    ) {}

    public function index(Request $request): Response
    {
        $user = $request->user();

        $teknisi = $user->teknisi;
        $seesAllWorkOrders = $user->can('work_orders.view_all');
        $seesSchedule = $seesAllWorkOrders || ($user->can('work_orders.view') && $teknisi);

        return Inertia::render('Dashboard', [
            'finance' => fn () => $user->can('finance.view') ? $this->cached('finance', fn () => $this->overview->finance()) : null,
            'people' => fn () => $user->can('dashboard.business_summary') ? $this->cached('people', fn () => $this->overview->people()) : null,
            'schedule' => fn () => $seesSchedule
                ? $this->overview->schedule($this->scheduleMonth($request), $seesAllWorkOrders ? null : $teknisi)
                : null,
            'attention' => fn () => $this->overview->attention($user),
            'network' => fn () => $user->can('network.view') ? $this->cached('network', fn () => $this->overview->network()) : null,
            'admin' => $user->can('dashboard.business_summary') ? $this->adminSummary() : null,
            'sales' => $user->isSalesPerson() && $user->sales ? $this->salesSummary($user) : null,
            'teknisi' => $user->hasRole('teknisi') && $user->teknisi ? $this->teknisiSummary($user) : null,
            'collector' => $user->hasRole('collector') ? $this->collectorSummary($user) : null,
        ]);
    }

    /**
     * Company-wide figures are the same for everyone allowed to see them and
     * the page polls every minute, so they are computed once a minute.
     *
     * @param  callable(): array<string, mixed>  $compute
     * @return array<string, mixed>
     */
    private function cached(string $block, callable $compute): array
    {
        return Cache::remember('dashboard.'.$block, self::CACHE_SECONDS, $compute);
    }

    /**
     * The calendar month asked for ("?schedule=YYYY-MM"), else this month.
     */
    private function scheduleMonth(Request $request): Carbon
    {
        $month = $request->query('schedule');

        if (is_string($month) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) {
            return Carbon::createFromFormat('Y-m-d', $month.'-01')->startOfMonth();
        }

        return Carbon::now()->startOfMonth();
    }

    private function adminSummary(): array
    {
        $now = Carbon::now();

        $periodInvoices = Invoice::query()
            ->where('period_year', $now->year)
            ->where('period_month', $now->month)
            ->where('amount', '>', 0)
            ->get(['status', 'amount']);

        $paid = $periodInvoices->where('status', 'paid');
        $unpaid = $periodInvoices->where('status', '!=', 'paid');

        $incomeTrend = collect(range(11, 0))->map(function (int $monthsAgo) use ($now) {
            $month = $now->copy()->startOfMonth()->subMonthsNoOverflow($monthsAgo);

            return [
                'label' => $month->translatedFormat('M'),
                'paid' => (float) Payment::query()
                    ->whereYear('paid_at', $month->year)
                    ->whereMonth('paid_at', $month->month)
                    ->sum('amount'),
                'pending' => 0.0,
            ];
        })->values();

        return [
            'active_clients' => Client::query()->where('status', 'active')->count(),
            'new_clients_this_month' => Client::query()
                ->whereYear('joined_at', $now->year)
                ->whereMonth('joined_at', $now->month)
                ->count(),
            'invoices' => [
                'count' => $periodInvoices->count(),
                'paid_count' => $paid->count(),
                'paid_total' => (float) $paid->sum('amount'),
                'unpaid_count' => $unpaid->count(),
                'unpaid_total' => (float) $unpaid->sum('amount'),
            ],
            'overdue_count' => Invoice::query()
                ->where('status', '!=', 'paid')
                ->where('due_date', '<', $now->toDateString())
                ->count(),
            'income_this_month' => (float) $incomeTrend->last()['paid'],
            'income_last_month' => (float) $incomeTrend->get($incomeTrend->count() - 2)['paid'],
            'new_clients_last_month' => Client::query()
                ->whereYear('joined_at', $now->copy()->subMonthNoOverflow()->year)
                ->whereMonth('joined_at', $now->copy()->subMonthNoOverflow()->month)
                ->count(),
            'income_trend' => $incomeTrend,
            'open_complaints' => Complaint::query()->where('status', '!=', 'closed')->count(),
            'active_work_orders' => WorkOrder::query()->whereIn('status', ['pending', 'in_progress', 'awaiting_approval'])->count(),
            'overdue_invoices' => Invoice::query()
                ->where('status', '!=', 'paid')
                ->where('due_date', '<', $now->toDateString())
                ->with('client:id,name')
                ->orderBy('due_date')
                ->limit(5)
                ->get(['id', 'client_id', 'amount', 'due_date', 'period_month', 'period_year']),
            'latest_complaints' => Complaint::query()
                ->where('status', '!=', 'closed')
                ->with('client:id,name')
                ->latest()
                ->limit(5)
                ->get(['id', 'client_id', 'subject', 'status', 'created_at']),
        ];
    }

    private function salesSummary(User $user): array
    {
        $sales = $user->sales;

        return [
            'clients_count' => $sales->clients()->count(),
            'active_clients' => $sales->clients()->where('status', 'active')->count(),
            ...$this->reports->setoranThisMonth($sales),
        ];
    }

    private function teknisiSummary(User $user): array
    {
        $now = Carbon::now();
        $workOrders = WorkOrder::query()->assignedTo($user->teknisi);

        return [
            'pending' => (clone $workOrders)->where('status', 'pending')->count(),
            'in_progress' => (clone $workOrders)->where('status', 'in_progress')->count(),
            'completed_this_month' => (clone $workOrders)
                ->where('status', 'completed')
                ->whereYear('completed_at', $now->year)
                ->whereMonth('completed_at', $now->month)
                ->count(),
            'upcoming' => (clone $workOrders)
                ->whereIn('status', ['pending', 'in_progress'])
                ->with('client:id,name')
                ->orderByRaw('scheduled_at is null')
                ->orderBy('scheduled_at')
                ->limit(5)
                ->get(['id', 'client_id', 'type', 'status', 'scheduled_at']),
        ];
    }

    private function collectorSummary(User $user): array
    {
        $now = Carbon::now();

        // Same rules as the Invoice page: no Rp0 bills, balance after
        // partial payments.
        $dueQuery = fn () => Invoice::query()
            ->where('status', '!=', 'paid')
            ->where('amount', '>', 0)
            ->where('due_date', '<=', $now->copy()->addDays(3)->toDateString())
            ->whereHas('client.collectorList', fn ($query) => $query->where('collector_id', $user->id))
            ->withSum('payments as paid_amount', 'amount');

        $due = $dueQuery()->get(['id', 'amount']);

        return [
            'due_list' => $dueQuery()
                ->with('client:id,name,phone')
                ->orderBy('due_date')
                ->limit(5)
                ->get(['id', 'client_id', 'amount', 'due_date']),
            'due_count' => $due->count(),
            'due_total' => (float) $due->sum(fn (Invoice $invoice): float => max(0.0, (float) $invoice->amount - (float) $invoice->paid_amount)),
            // Cash taken in person; backfilled "data lama" is not theirs.
            'cash_this_month' => (float) Payment::query()
                ->where('method', 'cash')
                ->where('is_history', false)
                ->where('collector_id', $user->id)
                ->whereYear('paid_at', $now->year)
                ->whereMonth('paid_at', $now->month)
                ->sum('amount'),
        ];
    }
}
