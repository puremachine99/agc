<?php

namespace App\Services\PaymentGateways;

use Illuminate\Support\Carbon;

readonly class PaymentWebhookResult
{
    /**
     * @param  'paid'|'pending'|'failed'  $status
     */
    public function __construct(
        public string $orderId,
        public string $status,
        public ?Carbon $paidAt = null,
    ) {}
}
