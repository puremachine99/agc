<?php

namespace App\Http\Controllers\Billing;

use App\Http\Controllers\Controller;
use App\Http\Requests\RecordPaymentHistoryRequest;
use App\Models\Client;
use App\Services\BillingService;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

class PaymentHistoryController extends Controller
{
    public function __construct(private readonly BillingService $billingService) {}

    public function store(RecordPaymentHistoryRequest $request, Client $client): RedirectResponse
    {
        $payments = $this->billingService->recordHistory(
            $client,
            $request->validated('rows'),
            $request->validated('method'),
            $request->validated('reference'),
            $request->validated('collector_id'),
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => count($payments).' bulan pembayaran berhasil dicatat.']);

        return back();
    }
}
