<?php

namespace App\Http\Controllers\Billing;

use App\Http\Controllers\Billing\Concerns\LoadsInvoiceClientDetails;
use App\Http\Controllers\Concerns\ReadsTableQuery;
use App\Http\Controllers\Controller;
use App\Http\Requests\BulkDeleteInvoicesRequest;
use App\Http\Requests\BulkMarkInvoicesPaidRequest;
use App\Http\Requests\BulkUpdateInvoicesRequest;
use App\Http\Requests\GenerateMonthlyInvoicesRequest;
use App\Http\Requests\PayInvoiceCashRequest;
use App\Http\Requests\UpdateInvoiceRequest;
use App\Models\Client;
use App\Models\CollectorList;
use App\Models\Invoice;
use App\Models\Package;
use App\Models\Payment;
use App\Models\PaymentAccount;
use App\Models\Sales;
use App\Models\User;
use App\Services\BillingService;
use App\Services\InvoiceMonitorService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class InvoiceController extends Controller
{
    use LoadsInvoiceClientDetails;
    use ReadsTableQuery;

    public function __construct(
        private readonly BillingService $billingService,
        private readonly InvoiceMonitorService $monitorService,
    ) {}

    private const SORTS = ['client', 'sales', 'period', 'amount', 'status', 'due_date', 'collector'];

    private const STATUSES = ['unpaid', 'pending', 'paid', 'failed'];

    private const DUE_STATES = ['overdue', 'upcoming'];

    /**
     * One page of invoices, filtered, searched and sorted in the database.
     * The detail relations (client history, payments, package changes) are
     * eager-loaded for that page only. `monitor` holds the owner's panel
     * (summary, trend, aging, collectors) over the same filters.
     */
    public function index(Request $request): Response
    {
        $filters = $this->filters($request);

        $query = Invoice::query()
            ->with($this->clientDetailRelations())
            ->withSum('payments as paid_amount', 'amount');
        $this->applyFilters($query, $filters);
        $this->applySort($query, $filters['sort'], $filters['direction']);

        return Inertia::render('billing/Invoices', [
            'invoices' => $query->paginate($filters['per_page'])->withQueryString(),
            'filters' => $filters,
            'stats' => $this->thisMonthStats(),
            'nextMonth' => fn (): array => $this->nextMonthPotential(),
            'generation' => fn (): ?array => $request->user()->can('invoices.generate') ? $this->generationPreview() : null,
            'monitor' => fn (): array => $this->monitorService->build(
                function (array $except) use ($filters): Builder {
                    $scoped = Invoice::query();
                    $this->applyFilters($scoped, $filters, $except);

                    return $scoped;
                },
                $filters['period'],
            ),
            'filterOptions' => fn (): array => $this->filterOptions(),
            'packageOptions' => fn () => Package::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'price']),
        ]);
    }

    /**
     * The client's billing history, loaded when an invoice's detail or
     * payment dialog opens instead of with every table row. Open to whoever
     * sees invoices, or to the collector the client is assigned to.
     */
    public function clientHistoryFor(Request $request, Invoice $invoice): JsonResponse
    {
        if (! $request->user()->can('invoices.view')) {
            abort_unless($request->user()->can('collector.view'), 403);
            $this->authorizeCollection($request, $invoice);
        }

        return response()->json($this->clientHistory($invoice->client));
    }

    public function pay(Invoice $invoice): JsonResponse
    {
        $result = $this->billingService->payViaGateway($invoice);

        return response()->json([
            'order_id' => $result->orderId,
            'token' => $result->token,
            'redirect_url' => $result->redirectUrl,
        ]);
    }

    public function payCash(PayInvoiceCashRequest $request, Invoice $invoice): RedirectResponse
    {
        $this->authorizeCollection($request, $invoice);

        $isTransfer = $request->validated('method') === 'transfer';
        $proofPath = $isTransfer ? $this->storeTransferProof($request) : null;
        $transfer = $isTransfer ? $this->transferDetails($request, $proofPath) : [];

        try {
            $this->billingService->payCashBatch(
                $invoice->client,
                $request->validated('items'),
                $request->user(),
                $request->validated('reference'),
                $request->validated('method') ?? 'cash',
                $transfer,
            );
        } catch (\Throwable $exception) {
            if ($proofPath) {
                Storage::disk(Payment::PROOF_DISK)->delete($proofPath);
            }

            throw $exception;
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => match (true) {
            ! $isTransfer => 'Pembayaran cash berhasil dicatat.',
            ($transfer['held_by'] ?? null) === Payment::HELD_BY_ADMIN => 'Pembayaran transfer ke rekening admin berhasil dicatat. Tidak perlu disetor.',
            default => 'Pembayaran transfer ke rekening kolektor berhasil dicatat.',
        }]);

        return back();
    }

    /**
     * Create the chosen month's invoice for every active client that doesn't
     * have one yet. Clients already billed for that month are left alone, so
     * pressing it twice never makes a second invoice.
     */
    public function generate(GenerateMonthlyInvoicesRequest $request): RedirectResponse
    {
        $year = $request->year();
        $month = $request->month();

        $created = $this->billingService->generateInvoicesFor($year, $month);
        $periodLabel = $month ? Carbon::create($year, $month, 1)->translatedFormat('F Y') : "sepanjang {$year}";

        Inertia::flash('toast', $created > 0
            ? ['type' => 'success', 'message' => "{$created} tagihan {$periodLabel} berhasil dibuat."]
            : ['type' => 'info', 'message' => "Semua client yang perlu ditagih sudah punya tagihan {$periodLabel}."]);

        return back();
    }

    /**
     * For the "Buat Tagihan" dialog: what generating the chosen year (or
     * one month of it) would create. Fetched when the dialog asks, so the
     * invoice list itself stays cheap to reload.
     */
    public function generatePreview(GenerateMonthlyInvoicesRequest $request): JsonResponse
    {
        return response()->json($this->billingService->previewInvoicesFor($request->year(), $request->month()));
    }

    public function update(UpdateInvoiceRequest $request, Invoice $invoice): RedirectResponse
    {
        $this->billingService->updateInvoice($invoice, $request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Invoice berhasil diubah.']);

        return back();
    }

    public function destroy(Invoice $invoice): RedirectResponse
    {
        $this->billingService->deleteInvoice($invoice);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Invoice berhasil dihapus.']);

        return back();
    }

    /**
     * Apply one amount and/or due date to every selected invoice. Each is
     * changed on its own, by the same rules as a single edit, so one that
     * can't be changed (waiting on Midtrans, partly paid above the new
     * amount…) is skipped with its reason and the rest still go through.
     */
    public function bulkUpdate(BulkUpdateInvoicesRequest $request): RedirectResponse
    {
        $amount = $request->validated('amount');
        $dueDate = $request->validated('due_date');

        $summary = $this->applyToEach($request->validated('invoice_ids'), function (Invoice $invoice) use ($amount, $dueDate): void {
            $this->billingService->updateInvoice($invoice, [
                'amount' => $amount ?? $invoice->amount,
                'due_date' => $dueDate ?? $invoice->due_date->toDateString(),
            ]);
        });

        $this->flashBulkResult($summary, 'diubah');

        return back();
    }

    /**
     * Mark every selected invoice paid: each gets a payment for what it
     * still owes, dated and paid the way the admin chose, and settles with
     * its commissions like any other payment. Ones already paid, waiting on
     * Midtrans or billed at Rp0 are skipped with their reason.
     */
    public function bulkMarkPaid(BulkMarkInvoicesPaidRequest $request): RedirectResponse
    {
        $user = $request->user();
        $method = $request->validated('method');
        $reference = $request->validated('reference');
        $chosenDate = Carbon::parse($request->validated('paid_at'));
        // Today keeps the current time; a past date is recorded at noon so
        // it can't slip into the day before through a timezone shift.
        $paidAt = $chosenDate->isToday() ? Carbon::now() : $chosenDate->setTime(12, 0);

        $summary = $this->applyToEach(
            $request->validated('invoice_ids'),
            fn (Invoice $invoice) => $this->billingService->markPaid($invoice, $method, $user, $paidAt->copy(), $reference),
        );

        $this->flashBulkResult($summary, 'ditandai lunas');

        return back();
    }

    /**
     * Delete every selected invoice, each by the same rules as a single
     * delete; the ones that can't be deleted are skipped with their reason.
     */
    public function bulkDestroy(BulkDeleteInvoicesRequest $request): RedirectResponse
    {
        $summary = $this->applyToEach(
            $request->validated('invoice_ids'),
            fn (Invoice $invoice) => $this->billingService->deleteInvoice($invoice),
        );

        $this->flashBulkResult($summary, 'dihapus');

        return back();
    }

    /**
     * @param  list<int>  $invoiceIds
     * @param  callable(Invoice): void  $action
     * @return array{done: int, failed: list<string>}
     */
    private function applyToEach(array $invoiceIds, callable $action): array
    {
        $done = 0;
        $failed = [];

        $invoices = Invoice::query()
            ->whereKey($invoiceIds)
            ->with('client:id,name')
            ->get();

        foreach ($invoices as $invoice) {
            try {
                $action($invoice);
                $done++;
            } catch (ValidationException $exception) {
                $period = Carbon::create($invoice->period_year, $invoice->period_month, 1)->translatedFormat('M Y');
                $failed[] = ($invoice->client?->name ?? 'Invoice #'.$invoice->id)." ({$period}): ".collect($exception->errors())->flatten()->first();
            }
        }

        return ['done' => $done, 'failed' => $failed];
    }

    /**
     * @param  array{done: int, failed: list<string>}  $summary
     */
    private function flashBulkResult(array $summary, string $verb): void
    {
        $failedCount = count($summary['failed']);

        if ($failedCount === 0) {
            Inertia::flash('toast', ['type' => 'success', 'message' => "{$summary['done']} invoice berhasil {$verb}."]);

            return;
        }

        $reasons = collect($summary['failed'])->take(3)->implode(' • ');
        $more = $failedCount > 3 ? ' • dan '.($failedCount - 3).' lainnya' : '';

        Inertia::flash('toast', [
            'type' => $summary['done'] > 0 ? 'warning' : 'error',
            'message' => "{$summary['done']} invoice {$verb}, {$failedCount} dilewati: {$reasons}{$more}",
        ]);
    }

    /**
     * @return array{search: string|null, status: string|null, due: string|null, period: string|null, sales_id: int|null, collector: string|null, sort: string, direction: 'asc'|'desc', per_page: int}
     */
    private function filters(Request $request): array
    {
        [$sort, $direction] = $this->sorting($request, self::SORTS, 'period');

        $status = $request->query('status');
        $period = $request->query('period');
        $collector = $request->query('collector');
        $salesId = $request->query('sales_id');
        $due = $request->query('due');

        return [
            'search' => $this->searchTerm($request),
            'status' => in_array($status, self::STATUSES, true) ? $status : null,
            'due' => in_array($due, self::DUE_STATES, true) ? $due : null,
            'period' => is_string($period) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $period) ? $period : null,
            'sales_id' => is_string($salesId) && ctype_digit($salesId) ? (int) $salesId : null,
            'collector' => $collector === 'unassigned' || (is_string($collector) && ctype_digit($collector)) ? $collector : null,
            'sort' => $sort,
            'direction' => $direction,
            'per_page' => $this->perPage($request),
        ];
    }

    /**
     * Columns are qualified so the monitor's aggregates can join or nest
     * subqueries on top of this without ambiguity.
     *
     * @param  Builder<Invoice>  $query
     * @param  array{search: string|null, status: string|null, due: string|null, period: string|null, sales_id: int|null, collector: string|null}  $filters
     * @param  list<string>  $except  Filters to leave out (e.g. the trend ignores the period).
     */
    private function applyFilters(Builder $query, array $filters, array $except = []): void
    {
        $filters = array_merge($filters, array_fill_keys($except, null));

        $query
            // Rp0 invoices (free months) have nothing to collect, so they are
            // left out of the list and every total built on it.
            ->where('invoices.amount', '>', 0)
            ->when($filters['search'], function (Builder $query, string $search): void {
                $pattern = $this->likePattern($search);

                $query->whereHas('client', fn (Builder $client) => $client->where(function (Builder $client) use ($search, $pattern): void {
                    $client->where('name', 'like', $pattern)
                        ->orWhere('phone', 'like', $pattern)
                        ->orWhereHas('sales', fn (Builder $sales) => $sales->where('name', 'like', $pattern));

                    if (ctype_digit($search)) {
                        $client->orWhere('id', (int) $search);
                    }
                }));
            })
            ->when($filters['status'], fn (Builder $query, string $status) => $query->where('invoices.status', $status))
            ->when($filters['due'], fn (Builder $query, string $due) => $query
                ->where('invoices.status', '<>', 'paid')
                ->where('invoices.due_date', $due === 'overdue' ? '<' : '>=', Carbon::today()->toDateString()))
            ->when($filters['period'], function (Builder $query, string $period): void {
                [$year, $month] = array_map('intval', explode('-', $period));

                $query->where('invoices.period_year', $year)->where('invoices.period_month', $month);
            })
            ->when($filters['sales_id'], fn (Builder $query, int $salesId) => $query->whereHas('client', fn (Builder $client) => $client->where('sales_id', $salesId)))
            ->when($filters['collector'] === 'unassigned', fn (Builder $query) => $query->whereHas(
                'client',
                fn (Builder $client) => $client->whereDoesntHave('collectorList', fn (Builder $list) => $list->whereNotNull('collector_id')),
            ))
            ->when(is_string($filters['collector']) && ctype_digit($filters['collector']), fn (Builder $query) => $query->whereHas(
                'client.collectorList',
                fn (Builder $list) => $list->where('collector_id', (int) $filters['collector']),
            ));
    }

    /**
     * Sort by an invoice column or, for client/sales/collector, by a name
     * looked up through a correlated subquery (keeps the select clean).
     *
     * @param  Builder<Invoice>  $query
     * @param  'asc'|'desc'  $direction
     */
    private function applySort(Builder $query, string $sort, string $direction): void
    {
        match ($sort) {
            'client' => $query->orderBy(
                Client::query()->select('name')->whereColumn('clients.id', 'invoices.client_id'),
                $direction,
            ),
            'sales' => $query->orderBy(
                Sales::query()->select('sales.name')
                    ->join('clients', 'clients.sales_id', '=', 'sales.id')
                    ->whereColumn('clients.id', 'invoices.client_id'),
                $direction,
            ),
            'collector' => $query->orderBy(
                User::query()->select('users.name')
                    ->join('collector_lists', 'collector_lists.collector_id', '=', 'users.id')
                    ->join('clients', 'clients.collector_list_id', '=', 'collector_lists.id')
                    ->whereColumn('clients.id', 'invoices.client_id'),
                $direction,
            ),
            'period' => $query->orderBy('period_year', $direction)->orderBy('period_month', $direction),
            default => $query->orderBy($sort, $direction),
        };

        $query->orderBy('invoices.id', $direction);
    }

    /**
     * This month's billing totals, independent of the table filters.
     *
     * @return array{count: int, total: float, unpaid_total: float, paid_total: float}
     */
    private function thisMonthStats(): array
    {
        $now = Carbon::now();

        $row = Invoice::query()
            ->where('period_year', $now->year)
            ->where('period_month', $now->month)
            ->where('amount', '>', 0)
            ->selectRaw('count(*) as invoice_count, coalesce(sum(amount), 0) as total')
            ->selectRaw("coalesce(sum(case when status = 'paid' then amount else 0 end), 0) as paid_total")
            ->toBase()
            ->first();

        return [
            'count' => (int) $row->invoice_count,
            'total' => (float) $row->total,
            'unpaid_total' => (float) $row->total - (float) $row->paid_total,
            'paid_total' => (float) $row->paid_total,
        ];
    }

    /**
     * What next month should bring in: every active client with a package is
     * billed then, at the amount of the invoice already made for it (e.g.
     * prepaid) or else at their current package price, the same amount the
     * monthly generator will use.
     *
     * @return array{year: int, month: int, client_count: int, total: float, prepaid_total: float}
     */
    private function nextMonthPotential(): array
    {
        $next = Carbon::now()->startOfMonth()->addMonthNoOverflow();

        $nextInvoice = fn (string $column) => Invoice::query()
            ->select($column)
            ->whereColumn('invoices.client_id', 'clients.id')
            ->where('period_year', $next->year)
            ->where('period_month', $next->month)
            ->limit(1);

        $perClient = Client::query()
            ->where('clients.status', 'active')
            ->join('packages', 'packages.id', '=', 'clients.package_id')
            ->where('packages.price', '>', 0)
            ->select('packages.price')
            ->addSelect(['next_amount' => $nextInvoice('amount'), 'next_status' => $nextInvoice('status')]);

        $row = DB::query()
            ->fromSub($perClient, 'per_client')
            ->selectRaw('count(*) as client_count')
            ->selectRaw('coalesce(sum(coalesce(next_amount, price)), 0) as total')
            ->selectRaw("coalesce(sum(case when next_status = 'paid' then next_amount else 0 end), 0) as prepaid_total")
            ->first();

        return [
            'year' => $next->year,
            'month' => $next->month,
            'client_count' => (int) $row->client_count,
            'total' => (float) $row->total,
            'prepaid_total' => (float) $row->prepaid_total,
        ];
    }

    /**
     * For the "Buat Tagihan" button: the years that can be billed, and how
     * many invoices this month still lacks (the button's badge).
     *
     * @return array{years: list<int>, current_year: int, current_month: int, current_missing: int}
     */
    private function generationPreview(): array
    {
        $now = Carbon::now();

        return [
            'years' => GenerateMonthlyInvoicesRequest::availableYears(),
            'current_year' => $now->year,
            'current_month' => $now->month,
            'current_missing' => $this->billingService->previewMonthlyInvoices($now->month, $now->year)['missing_count'],
        ];
    }

    /**
     * Choices for the filter dropdowns: every billed period, every sales and
     * every user currently holding a collection list.
     *
     * @return array{periods: list<array{year: int, month: int}>, sales: mixed, collectors: mixed}
     */
    private function filterOptions(): array
    {
        return [
            'periods' => Invoice::query()
                ->select('period_year', 'period_month')
                ->distinct()
                ->orderByDesc('period_year')
                ->orderByDesc('period_month')
                ->toBase()
                ->get()
                ->map(fn (object $row): array => ['year' => (int) $row->period_year, 'month' => (int) $row->period_month])
                ->all(),
            'sales' => Sales::query()->orderBy('name')->get(['id', 'name']),
            'collectors' => User::query()
                ->whereIn('id', CollectorList::query()->whereNotNull('collector_id')->select('collector_id'))
                ->orderBy('name')
                ->get(['id', 'name']),
        ];
    }

    /**
     * The account a transfer went into (picked, or saved along with this
     * payment) as a copy kept on the payment, plus where the money now sits.
     *
     * @return array<string, mixed>
     */
    private function transferDetails(PayInvoiceCashRequest $request, string $proofPath): array
    {
        $account = $request->filled('payment_account_id')
            ? PaymentAccount::query()->usableBy($request->user())->findOrFail($request->validated('payment_account_id'))
            : PaymentAccount::create([
                'owner_type' => $request->validated('new_account.owner_type') ?? PaymentAccount::OWNER_COLLECTOR,
                'user_id' => ($request->validated('new_account.owner_type') ?? PaymentAccount::OWNER_COLLECTOR) === PaymentAccount::OWNER_COLLECTOR
                    ? $request->user()->id
                    : null,
                'bank' => $request->validated('new_account.bank'),
                'account_number' => $request->validated('new_account.account_number'),
                'account_name' => $request->validated('new_account.account_name'),
            ]);

        return [
            'held_by' => $account->heldBy(),
            'payment_account_id' => $account->id,
            'transfer_bank' => $account->bank,
            'transfer_account_number' => $account->account_number,
            'transfer_account_name' => $account->account_name,
            'transfer_proof_path' => $proofPath,
        ];
    }

    private function storeTransferProof(PayInvoiceCashRequest $request): string
    {
        $path = Storage::disk(Payment::PROOF_DISK)->putFile(Payment::PROOF_FOLDER, $request->file('proof'));

        if ($path === false) {
            throw ValidationException::withMessages(['proof' => 'Bukti transfer gagal disimpan di server. Coba lagi.']);
        }

        return $path;
    }

    private function authorizeCollection(Request $request, Invoice $invoice): void
    {
        $user = $request->user();
        $invoice->loadMissing('client.collectorList');

        abort_if(
            ! $user->can('collector.view_all') && $invoice->client->collectorList?->collector_id !== $user->id,
            403,
            'Tagihan ini tidak ditugaskan ke Anda.',
        );
    }
}
