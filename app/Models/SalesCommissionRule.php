<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['sales_id', 'type', 'first_join_amount', 'monthly_amount', 'monthly_from_second_payment'])]
class SalesCommissionRule extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'first_join_amount' => 'float',
            'monthly_amount' => 'float',
            'monthly_from_second_payment' => 'boolean',
        ];
    }

    public function firstJoinAmount(): float
    {
        return (float) $this->first_join_amount;
    }

    /**
     * The monthly commission this rule pays on the given invoice: nothing on
     * a client's first invoice when the deal with this sales starts monthly
     * commissions from the second payment (their first-join fee already
     * takes the whole first payment).
     */
    public function monthlyAmountFor(bool $isFirstInvoice): float
    {
        if ($isFirstInvoice && $this->monthly_from_second_payment) {
            return 0.0;
        }

        return (float) $this->monthly_amount;
    }

    public function sales(): BelongsTo
    {
        return $this->belongsTo(Sales::class);
    }
}
