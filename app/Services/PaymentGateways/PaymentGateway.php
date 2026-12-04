<?php

namespace App\Services\PaymentGateways;

use App\Models\Invoice;
use Illuminate\Http\Request;

/**
 * Abstraction over whichever third-party payment gateway is currently
 * wired up (see config('services.payment_gateway.driver')). Swapping
 * providers means writing a new implementation of this contract and
 * changing that config value — nothing else in the app should know
 * which gateway is behind it.
 */
interface PaymentGateway
{
    /**
     * Start a payment transaction for an invoice and return what the
     * frontend needs to redirect the client to pay.
     */
    public function charge(Invoice $invoice): PaymentChargeResult;

    /**
     * Interpret an inbound webhook/callback request from the gateway.
     */
    public function handleWebhook(Request $request): PaymentWebhookResult;
}
