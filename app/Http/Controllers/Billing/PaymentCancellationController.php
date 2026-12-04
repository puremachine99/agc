<?php

namespace App\Http\Controllers\Billing;

use App\Http\Controllers\Controller;
use App\Http\Requests\RequestPaymentCancellationRequest;
use App\Http\Requests\ReviewPaymentCancellationRequest;
use App\Models\Payment;
use App\Models\PaymentCancellationRequest;
use App\Services\PaymentCancellationService;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

/**
 * Collectors/sales ask for a mistaken payment to be cancelled; an admin
 * approves (carries it out) or rejects it. Both are shown on Setoran.
 */
class PaymentCancellationController extends Controller
{
    public function __construct(private readonly PaymentCancellationService $cancellations) {}

    public function store(RequestPaymentCancellationRequest $request, Payment $payment): RedirectResponse
    {
        $this->cancellations->request($request->user(), $payment, $request->validated('reason'));

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Pengajuan pembatalan terkirim, menunggu admin.']);

        return back();
    }

    public function approve(ReviewPaymentCancellationRequest $request, PaymentCancellationRequest $cancellation): RedirectResponse
    {
        $this->cancellations->approve($cancellation, $request->user(), $request->validated('note'));

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Pembayaran dibatalkan; invoice, komisi & setoran sudah disesuaikan.']);

        return back();
    }

    public function reject(ReviewPaymentCancellationRequest $request, PaymentCancellationRequest $cancellation): RedirectResponse
    {
        $this->cancellations->reject($cancellation, $request->user(), $request->validated('note'));

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Pengajuan pembatalan ditolak.']);

        return back();
    }
}
