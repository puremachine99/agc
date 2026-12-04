<?php

namespace App\Services\PaymentGateways;

readonly class PaymentChargeResult
{
    public function __construct(
        public string $orderId,
        public string $token,
        public string $redirectUrl,
    ) {}
}
