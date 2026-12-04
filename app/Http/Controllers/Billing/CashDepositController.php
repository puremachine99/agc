<?php

namespace App\Http\Controllers\Billing;

use App\Http\Controllers\Controller;
use App\Http\Requests\RejectCashDepositRequest;
use App\Http\Requests\SubmitCashDepositRequest;
use App\Models\CashDeposit;
use App\Models\Payment;
use App\Models\PaymentCancellationRequest;
use App\Models\User;
use App\Services\CashDepositService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Setoran: collectors hand over the money they took (cash, or clients'
 * transfers to their own account) with a proof of transfer, and the office
 * verifies it and sees what each collector still holds.
 */
class CashDepositController extends Controller
{
    public function __construct(private readonly CashDepositService $deposits) {}

    /**
     * A collector sees their own balance, the payments they can still
     * deposit and their setoran; whoever receives deposits sees every
     * collector's balance and the setoran waiting for verification.
     */
    public function index(Request $request): Response
    {
        $user = $request->user();
        $canReview = $user->can('collector.receive_deposits');
        $canSubmit = $user->can('collector.submit_deposits');

        abort_unless($canReview || $canSubmit, 403);

        $now = Carbon::now();
        $year = (int) $request->query('year', (string) $now->year);
        $month = (int) $request->query('month', (string) $now->month);
        $month = $month >= 1 && $month <= 12 ? $month : $now->month;
        $year = $year >= 2000 && $year <= $now->year + 1 ? $year : $now->year;
        $collectorParam = $request->query('collector');
        $collectorFilter = $canReview && is_string($collectorParam) && ctype_digit($collectorParam) ? (int) $collectorParam : null;

        $start = Carbon::create($year, $month, 1)->startOfMonth();
        $end = $start->copy()->endOfMonth();

        // Someone who only submits is limited to their own setoran.
        $visible = fn (): Builder => CashDeposit::query()
            ->when(! $canReview, fn (Builder $query) => $query->where('collector_id', $user->id))
            ->when($collectorFilter, fn (Builder $query, int $id) => $query->where('collector_id', $id));

        $relations = [
            'collector:id,name',
            'reviewer:id,name',
            'payments:id,cash_deposit_id,invoice_id,collector_id,method,amount,paid_at,reference',
            'payments.invoice:id,client_id,period_month,period_year',
            'payments.invoice.client:id,name,village',
        ];

        $pending = $visible()
            ->where('status', CashDeposit::PENDING)
            ->with($relations)
            ->oldest()
            ->get();

        $history = $visible()
            ->where('status', '<>', CashDeposit::PENDING)
            ->where(fn (Builder $query) => $query->whereBetween('reviewed_at', [$start, $end]))
            ->with($relations)
            ->latest('reviewed_at')
            ->get();

        $ownBalance = $this->deposits->balancesByCollector($user->id)[$user->id] ?? null;
        $canRequestCancellation = $user->can('collector.request_cancellation');
        $canReviewCancellations = $user->can('payments.delete');

        return Inertia::render('collector/Deposits', [
            'canReview' => $canReview,
            'canSubmit' => $canSubmit,
            'selectedYear' => $year,
            'selectedMonth' => $month,
            'selectedCollector' => $collectorFilter,
            'myBalance' => [
                'available' => $ownBalance['available'] ?? 0.0,
                'available_count' => $ownBalance['available_count'] ?? 0,
                'pending' => $ownBalance['pending'] ?? 0.0,
                'pending_count' => $ownBalance['pending_count'] ?? 0,
            ],
            'myPayments' => $canSubmit ? $this->availablePayments($user) : [],
            'balances' => $canReview ? $this->collectorBalances() : [],
            'pending' => $pending->map(fn (CashDeposit $deposit): array => $this->present($deposit))->values(),
            'history' => $history->map(fn (CashDeposit $deposit): array => $this->present($deposit))->values(),
            'canRequestCancellation' => $canRequestCancellation,
            'canReviewCancellations' => $canReviewCancellations,
            'cancellationRequests' => $this->cancellationRequests($user->id, $canReviewCancellations),
            'collectorOptions' => $canReview
                ? User::query()
                    ->whereIn('id', Payment::query()->whereNotNull('collector_id')->where('is_history', false)->select('collector_id'))
                    ->orderBy('name')
                    ->get(['id', 'name'])
                : [],
        ]);
    }

    /**
     * The collector submits a setoran for the payments they picked.
     */
    public function submit(SubmitCashDepositRequest $request): RedirectResponse
    {
        $deposit = $this->deposits->submit(
            $request->user(),
            array_values(array_map('intval', $request->validated('payment_ids'))),
            $request->validated('method'),
            (float) $request->validated('expected_total'),
            $request->file('proof'),
            $request->validated('notes'),
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Setoran Rp'.number_format($deposit->amount, 0, ',', '.').' terkirim, menunggu verifikasi.']);

        return back();
    }

    public function approve(Request $request, CashDeposit $deposit): RedirectResponse
    {
        $this->deposits->approve($deposit, $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Setoran '.($deposit->collector?->name ?? '').' diterima.']);

        return back();
    }

    public function reject(RejectCashDepositRequest $request, CashDeposit $deposit): RedirectResponse
    {
        $this->deposits->reject($deposit, $request->user(), $request->validated('reason'));

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Setoran ditolak, pembayarannya kembali ke saldo kolektor.']);

        return back();
    }

    /**
     * A collector withdraws their own setoran before it is verified.
     */
    public function cancel(Request $request, CashDeposit $deposit): RedirectResponse
    {
        abort_unless($deposit->collector_id === $request->user()->id, 403);

        $this->deposits->cancel($deposit);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Setoran dibatalkan.']);

        return back();
    }

    /**
     * An admin got the collector's money in person: everything the
     * collector holds outside a pending setoran is received now.
     */
    public function store(Request $request, User $collector): RedirectResponse
    {
        $validated = $request->validate([
            'expected_total' => ['required', 'numeric', 'min:0'],
        ]);

        $deposit = $this->deposits->receiveInPerson($collector, $request->user(), (float) $validated['expected_total']);

        Inertia::flash('toast', $deposit
            ? ['type' => 'success', 'message' => "Setoran {$collector->name} diterima ({$deposit->payments_count} pembayaran)."]
            : ['type' => 'info', 'message' => "Tidak ada uang {$collector->name} yang perlu disetor."]);

        return back();
    }

    /**
     * The proof image, shown only to its collector and to whoever verifies.
     */
    public function proof(Request $request, CashDeposit $deposit): StreamedResponse
    {
        $user = $request->user();

        abort_unless($deposit->collector_id === $user->id || $user->can('collector.receive_deposits'), 403);
        abort_unless($deposit->proof_path && Storage::disk(CashDeposit::PROOF_DISK)->exists($deposit->proof_path), 404);

        return Storage::disk(CashDeposit::PROOF_DISK)->response($deposit->proof_path);
    }

    /**
     * @return list<array{id: int, collector_id: int|null, client: string, village: string|null, period_month: int|null, period_year: int|null, method: string, amount: float, paid_at: string, reference: string|null}>
     */
    private function availablePayments(User $collector): array
    {
        return Payment::query()
            ->availableToDeposit()
            ->where('collector_id', $collector->id)
            ->with(['invoice:id,client_id,period_month,period_year', 'invoice.client:id,name,village'])
            ->orderBy('paid_at')
            ->get(['id', 'invoice_id', 'collector_id', 'method', 'amount', 'paid_at', 'reference'])
            ->map(fn (Payment $payment): array => $this->presentPayment($payment))
            ->values()
            ->all();
    }

    /**
     * Pending cancellation requests plus the last 30 days of answered ones:
     * everyone's for an admin who carries them out, otherwise the user's own.
     *
     * @return list<array<string, mixed>>
     */
    private function cancellationRequests(int $userId, bool $seesAll): array
    {
        return PaymentCancellationRequest::query()
            ->when(! $seesAll, fn (Builder $query) => $query->where('requested_by', $userId))
            ->where(fn (Builder $query) => $query
                ->where('status', PaymentCancellationRequest::PENDING)
                ->orWhere('reviewed_at', '>=', Carbon::now()->subDays(30)))
            ->with(['requester:id,name', 'reviewer:id,name', 'payment:id,deposited_at,cash_deposit_id'])
            ->orderByRaw('case when status = ? then 0 else 1 end', [PaymentCancellationRequest::PENDING])
            ->latest()
            ->limit(100)
            ->get()
            ->map(fn (PaymentCancellationRequest $cancellation): array => [
                'id' => $cancellation->id,
                'payment_id' => $cancellation->payment_id,
                'requested_by' => $cancellation->requested_by,
                'requester_name' => $cancellation->requester?->name ?? '-',
                'reason' => $cancellation->reason,
                'snapshot' => $cancellation->snapshot,
                // Where the money is now (it may have been handed in since).
                'deposit_status' => match (true) {
                    $cancellation->payment === null => null,
                    $cancellation->payment->deposited_at !== null => 'deposited',
                    $cancellation->payment->cash_deposit_id !== null => 'pending',
                    default => 'held',
                },
                'status' => $cancellation->status,
                'requested_at' => $cancellation->created_at->toIso8601String(),
                'reviewer_name' => $cancellation->reviewer?->name,
                'reviewed_at' => $cancellation->reviewed_at?->toIso8601String(),
                'review_note' => $cancellation->review_note,
            ])
            ->values()
            ->all();
    }

    /**
     * @return list<array{collector_id: int, collector_name: string, available: float, available_count: int, pending: float, pending_count: int, total: float, oldest_paid_at: string|null}>
     */
    private function collectorBalances(): array
    {
        $balances = $this->deposits->balancesByCollector();
        $names = User::query()->whereKey(array_keys($balances))->pluck('name', 'id');

        return collect($balances)
            ->map(fn (array $balance, int $id): array => [
                'collector_id' => $id,
                'collector_name' => $names[$id] ?? '-',
                'available' => $balance['available'],
                'available_count' => $balance['available_count'],
                'pending' => $balance['pending'],
                'pending_count' => $balance['pending_count'],
                'total' => $balance['available'] + $balance['pending'],
                'oldest_paid_at' => $balance['oldest_paid_at']?->toIso8601String(),
            ])
            ->sortByDesc('total')
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function present(CashDeposit $deposit): array
    {
        return [
            'id' => $deposit->id,
            'collector_id' => $deposit->collector_id,
            'collector_name' => $deposit->collector?->name ?? '-',
            'method' => $deposit->method,
            'amount' => $deposit->amount,
            'payments_count' => $deposit->payments_count,
            'status' => $deposit->status,
            'notes' => $deposit->notes,
            'proof_url' => $deposit->proof_path ? route('collector.deposits.proof', $deposit) : null,
            'submitted_at' => $deposit->created_at->toIso8601String(),
            'reviewed_at' => $deposit->reviewed_at?->toIso8601String(),
            'reviewer_name' => $deposit->reviewer?->name,
            'review_note' => $deposit->review_note,
            // A rejected setoran released its payments; only the count remains.
            'payments' => $deposit->payments->map(fn (Payment $payment): array => $this->presentPayment($payment))->values()->all(),
        ];
    }

    /**
     * @return array{id: int, collector_id: int|null, client: string, village: string|null, period_month: int|null, period_year: int|null, method: string, amount: float, paid_at: string, reference: string|null}
     */
    private function presentPayment(Payment $payment): array
    {
        return [
            'id' => $payment->id,
            'collector_id' => $payment->collector_id,
            'client' => $payment->invoice?->client?->name ?? '-',
            'village' => $payment->invoice?->client?->village,
            'period_month' => $payment->invoice?->period_month,
            'period_year' => $payment->invoice?->period_year,
            'method' => $payment->method,
            'amount' => (float) $payment->amount,
            'paid_at' => $payment->paid_at->toIso8601String(),
            'reference' => $payment->reference,
        ];
    }
}
