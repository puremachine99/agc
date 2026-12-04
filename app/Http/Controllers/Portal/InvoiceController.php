<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Services\BillingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

class InvoiceController extends Controller
{
    public function __construct(private readonly BillingService $billingService) {}

    public function index(): Response
    {
        $client = Auth::guard('client')->user();

        return Inertia::render('portal/Dashboard', [
            'client' => $client->only(['id', 'name', 'phone', 'email', 'router_ip']),
            'invoices' => $client->invoices()
                ->with('payments')
                ->orderByDesc('period_year')
                ->orderByDesc('period_month')
                ->get(),
        ]);
    }

    public function pay(Invoice $invoice): JsonResponse
    {
        abort_unless($invoice->client_id === Auth::guard('client')->id(), 403);

        $result = $this->billingService->payViaGateway($invoice);

        return response()->json([
            'order_id' => $result->orderId,
            'token' => $result->token,
            'redirect_url' => $result->redirectUrl,
        ]);
    }
}
