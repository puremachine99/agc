<?php

namespace App\Services;

use App\Models\SalesCommissionRule;

/**
 * A kepala's share of a referral's client: the kepala's own "self" rate on
 * that client minus what the referral was negotiated to get ("self" on the
 * referral's row), per payment and never below zero. The company pays the
 * kepala's normal rate in total, split between the two.
 */
readonly class KepalaCommissionShare
{
    public function __construct(
        public ?SalesCommissionRule $kepalaRule,
        public ?SalesCommissionRule $referralRule,
    ) {}

    public function firstJoinAmount(): float
    {
        return max(0.0, ($this->kepalaRule?->firstJoinAmount() ?? 0.0) - ($this->referralRule?->firstJoinAmount() ?? 0.0));
    }

    /**
     * Each side's "from the second payment" option applies to its own rate
     * first, so on a client's first payment a referral who starts monthly
     * from the second payment leaves the kepala's whole monthly rate.
     */
    public function monthlyAmountFor(bool $isFirstInvoice): float
    {
        return max(0.0, ($this->kepalaRule?->monthlyAmountFor($isFirstInvoice) ?? 0.0) - ($this->referralRule?->monthlyAmountFor($isFirstInvoice) ?? 0.0));
    }
}
