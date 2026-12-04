<?php

namespace App\Http\Controllers\Billing;

use App\Http\Controllers\Concerns\ReadsTableQuery;
use App\Http\Controllers\Controller;
use App\Http\Requests\UpdatePaymentRequest;
use App\Models\Client;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Sales;
use App\Models\User;
use App\Services\BillingService;
use App\Services\PaymentMonitorService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PaymentController extends Controller
{
    use ReadsTableQuery;

    public function __construct(
        private readonly BillingService $billingService,
        private readonly PaymentMonitorService $monitorService,
    ) {}

    private const SORTS = ['client', 'sales', 'period', 'amount', 'method', 'collector', 'paid_at'];

    private const DEPOSIT_STATES = ['held', 'deposited'];

    /**
     * One page of payments, filtered, searched and sorted in the database.
     * `stats` and `monitor` (trend, top collectors) follow the same filters.
     */
    public function index(Request $request): Response
    {
        $filters = $this->filters($request);

        $query = Payment::query()->with([
            'invoice:id,client_id,period_month,period_year,amount',
            'invoice.client:id,name,sales_id',
            'invoice.client.sales:id,name',
            'collector:id,name',
        ]);
        $this->applyFilters($query, $filters);
        $this->applySort($query, $filters['sort'], $filters['direction']);

        return Inertia::render('billing/Payments', [
            'payments' => $query->paginate($filters['per_page'])->withQueryString(),
            'filters' => $filters,
            'stats' => fn (): array => $this->monitorService->stats($this->scoped($filters)),
            'monitor' => fn (): array => $this->monitorService->build(
                fn (array $except): Builder => $this->scoped($filters, $except),
                $filters['date_from'],
                $filters['date_to'],
            ),
            'filterOptions' => fn (): array => [
                'sales' => Sales::query()->orderBy('name')->get(['id', 'name']),
                'collectors' => User::query()
                    ->whereIn('id', Payment::query()->whereNotNull('collector_id')->select('collector_id'))
                    ->orderBy('name')
                    ->get(['id', 'name']),
            ],
            'clients' => fn () => $request->user()->can('payments.record_history') ? $this->historyClients() : [],
            'collectorOptions' => fn () => User::query()->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function update(UpdatePaymentRequest $request, Payment $payment): RedirectResponse
    {
        $this->billingService->updatePayment($payment, $request->validated(), $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Pembayaran berhasil diperbarui.']);

        return back();
    }

    public function destroy(Request $request, Payment $payment): RedirectResponse
    {
        $this->billingService->deletePayment($payment, $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Pembayaran berhasil dihapus.']);

        return back();
    }

    /**
     * The client's proof of transfer, shown only to the collector who
     * recorded it and to whoever manages payments or verifies setoran.
     */
    public function proof(Request $request, Payment $payment): StreamedResponse
    {
        $user = $request->user();

        abort_unless(
            $payment->collector_id === $user->id || $user->can('payments.view') || $user->can('collector.receive_deposits'),
            403,
        );
        abort_unless($payment->transfer_proof_path && Storage::disk(Payment::PROOF_DISK)->exists($payment->transfer_proof_path), 404);

        return Storage::disk(Payment::PROOF_DISK)->response($payment->transfer_proof_path);
    }

    /**
     * @return array{search: string|null, method: string|null, date_from: string|null, date_to: string|null, collector: string|null, sales_id: int|null, deposit: string|null, sort: string, direction: 'asc'|'desc', per_page: int}
     */
    private function filters(Request $request): array
    {
        [$sort, $direction] = $this->sorting($request, self::SORTS, 'paid_at');
        $method = $request->query('method');
        $collector = $request->query('collector');
        $salesId = $request->query('sales_id');
        $deposit = $request->query('deposit');
        $dateFrom = $this->dateParam($request->query('date_from'));
        $dateTo = $this->dateParam($request->query('date_to'));

        if ($dateFrom !== null && $dateTo !== null && $dateFrom > $dateTo) {
            [$dateFrom, $dateTo] = [$dateTo, $dateFrom];
        }

        return [
            'search' => $this->searchTerm($request),
            'method' => in_array($method, PaymentMonitorService::METHODS, true) ? $method : null,
            'date_from' => $dateFrom,
            'date_to' => $dateTo,
            'collector' => $collector === 'none' || (is_string($collector) && ctype_digit($collector)) ? $collector : null,
            'sales_id' => is_string($salesId) && ctype_digit($salesId) ? (int) $salesId : null,
            'deposit' => in_array($deposit, self::DEPOSIT_STATES, true) ? $deposit : null,
            'sort' => $sort,
            'direction' => $direction,
            'per_page' => $this->perPage($request),
        ];
    }

    /**
     * A "YYYY-MM-DD" query value that is a real calendar date, or null.
     */
    private function dateParam(mixed $value): ?string
    {
        if (! is_string($value) || ! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $parts)) {
            return null;
        }

        return checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]) ? $value : null;
    }

    /**
     * A fresh payment query with the page filters applied, minus `$except`.
     *
     * @param  array{search: string|null, method: string|null, date_from: string|null, date_to: string|null, collector: string|null, sales_id: int|null, deposit: string|null}  $filters
     * @param  list<string>  $except
     * @return Builder<Payment>
     */
    private function scoped(array $filters, array $except = []): Builder
    {
        $query = Payment::query();
        $this->applyFilters($query, array_merge($filters, array_fill_keys($except, null)));

        return $query;
    }

    /**
     * Search matches the client (name, phone, id), its sales, the collector
     * or the payment reference. Columns are qualified so the monitor's
     * aggregates can nest subqueries on top.
     *
     * @param  Builder<Payment>  $query
     * @param  array{search: string|null, method: string|null, date_from: string|null, date_to: string|null, collector: string|null, sales_id: int|null, deposit: string|null}  $filters
     */
    private function applyFilters(Builder $query, array $filters): void
    {
        $query
            ->when($filters['method'], fn (Builder $query, string $method) => $query->where('payments.method', $method))
            ->when($filters['date_from'], fn (Builder $query, string $date) => $query->where('payments.paid_at', '>=', Carbon::parse($date)->startOfDay()))
            ->when($filters['date_to'], fn (Builder $query, string $date) => $query->where('payments.paid_at', '<', Carbon::parse($date)->addDay()->startOfDay()))
            ->when($filters['collector'] === 'none', fn (Builder $query) => $query->whereNull('payments.collector_id'))
            ->when(is_string($filters['collector']) && ctype_digit($filters['collector']), fn (Builder $query) => $query->where('payments.collector_id', (int) $filters['collector']))
            ->when($filters['sales_id'], fn (Builder $query, int $salesId) => $query->whereHas('invoice.client', fn (Builder $client) => $client->where('sales_id', $salesId)))
            ->when($filters['deposit'] === 'held', fn (Builder $query) => $query->undepositedCash())
            ->when($filters['deposit'] === 'deposited', fn (Builder $query) => $query->whereNotNull('payments.deposited_at'))
            ->when($filters['search'], function (Builder $query, string $search): void {
                $pattern = $this->likePattern($search);

                $query->where(function (Builder $query) use ($search, $pattern): void {
                    $query->where('payments.reference', 'like', $pattern)
                        ->orWhereHas('collector', fn (Builder $collector) => $collector->where('name', 'like', $pattern))
                        ->orWhereHas('invoice.client', function (Builder $client) use ($search, $pattern): void {
                            $client->where(function (Builder $client) use ($search, $pattern): void {
                                $client->where('name', 'like', $pattern)
                                    ->orWhere('phone', 'like', $pattern)
                                    ->orWhereHas('sales', fn (Builder $sales) => $sales->where('name', 'like', $pattern));

                                if (ctype_digit($search)) {
                                    $client->orWhere('id', (int) $search);
                                }
                            });
                        });
                });
            });
    }

    /**
     * @param  Builder<Payment>  $query
     * @param  'asc'|'desc'  $direction
     */
    private function applySort(Builder $query, string $sort, string $direction): void
    {
        match ($sort) {
            'client' => $query->orderBy(
                Client::query()->select('clients.name')
                    ->join('invoices', 'invoices.client_id', '=', 'clients.id')
                    ->whereColumn('invoices.id', 'payments.invoice_id'),
                $direction,
            ),
            'sales' => $query->orderBy(
                Sales::query()->select('sales.name')
                    ->join('clients', 'clients.sales_id', '=', 'sales.id')
                    ->join('invoices', 'invoices.client_id', '=', 'clients.id')
                    ->whereColumn('invoices.id', 'payments.invoice_id'),
                $direction,
            ),
            'period' => $query->orderBy(
                Invoice::query()->selectRaw('period_year * 100 + period_month')->whereColumn('invoices.id', 'payments.invoice_id'),
                $direction,
            ),
            'collector' => $query->orderBy(
                User::query()->select('name')->whereColumn('users.id', 'payments.collector_id'),
                $direction,
            ),
            default => $query->orderBy($sort, $direction),
        };

        $query->orderBy('payments.id', $direction);
    }

    /**
     * Clients for the "Input Riwayat" picker. `history_since` is the earliest
     * period already backfilled by an admin (`is_history` payments) — those
     * clients are shown as done. `collector_id` is the PIC of the client's
     * collector list, the default collector of a new entry.
     *
     * @return Collection<int, Client>
     */
    private function historyClients(): Collection
    {
        $historySince = Payment::query()
            ->join('invoices', 'invoices.id', '=', 'payments.invoice_id')
            ->where('payments.is_history', true)
            ->groupBy('invoices.client_id')
            ->selectRaw('invoices.client_id, MIN(invoices.period_year * 100 + invoices.period_month) as since')
            ->pluck('since', 'client_id');

        return Client::query()
            ->with(['package:id,price', 'collectorList:id,collector_id', 'sales:id,name'])
            ->orderBy('name')
            ->get(['id', 'name', 'sales_id', 'package_id', 'collector_list_id', 'phone'])
            ->each(function (Client $client) use ($historySince) {
                $client->setAttribute(
                    'history_since',
                    isset($historySince[$client->id]) ? (int) $historySince[$client->id] : null,
                );
                $client->setAttribute('collector_id', $client->collectorList?->collector_id);
            });
    }
}
