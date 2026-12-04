<?php

namespace App\Models;

use Database\Factories\CommissionPayoutFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One monthly commission payroll transfer to a sales: the pending
 * commissions it settled, and the bank account it was sent to at the time.
 * An "external" payout records imported-history commissions that were
 * already paid outside the app — no transfer, no bank account.
 */
#[Fillable([
    'sales_id', 'period_year', 'period_month', 'amount', 'commissions_count', 'method',
    'bank_name', 'bank_account_number', 'bank_account_name', 'reference', 'paid_by', 'paid_at',
])]
class CommissionPayout extends Model
{
    public const METHOD_TRANSFER = 'transfer';

    public const METHOD_EXTERNAL = 'external';

    /** @use HasFactory<CommissionPayoutFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'amount' => 'float',
            'period_year' => 'integer',
            'period_month' => 'integer',
            'commissions_count' => 'integer',
            'paid_at' => 'datetime',
        ];
    }

    public function sales(): BelongsTo
    {
        return $this->belongsTo(Sales::class);
    }

    public function commissions(): HasMany
    {
        return $this->hasMany(Commission::class);
    }

    public function paidBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'paid_by');
    }
}
