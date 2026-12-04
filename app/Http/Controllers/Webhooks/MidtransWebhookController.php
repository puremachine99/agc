<?php

namespace App\Http\Controllers\Webhooks;

use App\Http\Controllers\Controller;
use App\Services\BillingService;
use App\Services\PaymentGateways\PaymentGateway;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MidtransWebhookController extends Controller
{
    public function handle(Request $request, PaymentGateway $gateway, BillingService $billingService): JsonResponse
    {
        $result = $gateway->handleWebhook($request);

        $billingService->confirmGatewayPayment($result);

        return response()->json(['status' => 'ok']);
    }
}
