<?php

namespace App\Services;

use App\Models\Payment;
use App\Models\PaymentCancellationRequest;
use App\Models\User;
use App\Notifications\PaymentCancellationRequested;
use App\Notifications\PaymentCancellationReviewed;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Collectors and sales can't undo a payment themselves: they ask, with a
 * reason, and an admin carries it out (the payment is deleted together with
 * everything it settled, see {@see BillingService::deletePayment()}) or
 * rejects it with a note.
 */
class PaymentCancellationService
{
    public function __construct(private readonly BillingService $billing) {}

    public function request(User $requester, Payment $payment, string $reason): PaymentCancellationRequest
    {
        $cancellation = DB::transaction(function () use ($requester, $payment, $reason): PaymentCancellationRequest {
            $payment = Payment::query()->lockForUpdate()->findOrFail($payment->id);

            if ($payment->collector_id !== $requester->id) {
                throw ValidationException::withMessages([
                    'reason' => 'Anda hanya bisa mengajukan pembatalan untuk pembayaran yang Anda catat sendiri.',
                ]);
            }

            if (! in_array($payment->method, Payment::HELD_METHODS, true) || $payment->is_history) {
                throw ValidationException::withMessages([
                    'reason' => 'Pembayaran ini tidak bisa diajukan pembatalan.',
                ]);
            }

            $alreadyAsked = PaymentCancellationRequest::query()
                ->where('payment_id', $payment->id)
                ->where('status', PaymentCancellationRequest::PENDING)
                ->exists();

            if ($alreadyAsked) {
                throw ValidationException::withMessages([
                    'reason' => 'Pembatalan pembayaran ini sudah diajukan dan sedang menunggu admin.',
                ]);
            }

            return PaymentCancellationRequest::create([
                'payment_id' => $payment->id,
                'requested_by' => $requester->id,
                'reason' => $reason,
                'snapshot' => $this->snapshot($payment),
                'status' => PaymentCancellationRequest::PENDING,
            ]);
        });

        Log::info('Payment cancellation requested', ['request_id' => $cancellation->id, 'payment_id' => $payment->id, 'user_id' => $requester->id]);

        User::query()
            ->withPermission('payments.delete')
            ->whereKeyNot($requester->id)
            ->each(fn (User $admin) => $admin->notify(new PaymentCancellationRequested($cancellation)));

        return $cancellation;
    }

    /**
     * Carry the cancellation out: the payment goes, the invoice reopens, its
     * unpaid commissions are revoked and its setoran is re-totalled.
     */
    public function approve(PaymentCancellationRequest $cancellation, User $admin, ?string $note): void
    {
        DB::transaction(function () use ($cancellation, $admin, $note): void {
            $cancellation = $this->lockPending($cancellation);

            if ($cancellation->payment_id !== null && ($payment = Payment::find($cancellation->payment_id))) {
                $this->billing->deletePayment($payment, $admin);
            }

            $cancellation->update([
                'status' => PaymentCancellationRequest::APPROVED,
                'reviewed_by' => $admin->id,
                'reviewed_at' => Carbon::now(),
                'review_note' => $note,
            ]);
        });

        $this->notifyRequester($cancellation->refresh());
    }

    public function reject(PaymentCancellationRequest $cancellation, User $admin, string $note): void
    {
        DB::transaction(function () use ($cancellation, $admin, $note): void {
            $this->lockPending($cancellation)->update([
                'status' => PaymentCancellationRequest::REJECTED,
                'reviewed_by' => $admin->id,
                'reviewed_at' => Carbon::now(),
                'review_note' => $note,
            ]);
        });

        Log::info('Payment cancellation rejected', ['request_id' => $cancellation->id, 'admin_id' => $admin->id]);

        $this->notifyRequester($cancellation->refresh());
    }

    /**
     * What the payment was when asked about, kept because approving deletes it.
     *
     * @return array{client: string, period_month: int|null, period_year: int|null, method: string, amount: float, paid_at: string, collector: string|null, deposit_status: string}
     */
    private function snapshot(Payment $payment): array
    {
        $payment->loadMissing(['invoice:id,client_id,period_month,period_year', 'invoice.client:id,name', 'collector:id,name']);

        return [
            'client' => $payment->invoice?->client?->name ?? '-',
            'period_month' => $payment->invoice?->period_month,
            'period_year' => $payment->invoice?->period_year,
            'method' => $payment->method,
            'amount' => (float) $payment->amount,
            'paid_at' => $payment->paid_at->toIso8601String(),
            'collector' => $payment->collector?->name,
            'deposit_status' => $payment->deposited_at !== null ? 'deposited' : ($payment->cash_deposit_id !== null ? 'pending' : 'held'),
        ];
    }

    private function lockPending(PaymentCancellationRequest $cancellation): PaymentCancellationRequest
    {
        $cancellation = PaymentCancellationRequest::query()->lockForUpdate()->findOrFail($cancellation->id);

        if (! $cancellation->isPending()) {
            throw ValidationException::withMessages([
                'cancellation' => 'Pengajuan ini sudah diproses sebelumnya.',
            ]);
        }

        return $cancellation;
    }

    private function notifyRequester(PaymentCancellationRequest $cancellation): void
    {
        $cancellation->requester?->notify(new PaymentCancellationReviewed($cancellation));
    }
}
