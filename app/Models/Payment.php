<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Appends;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['invoice_id', 'collector_id', 'method', 'amount', 'reference', 'is_history', 'paid_at', 'deposited_at', 'deposit_received_by', 'cash_deposit_id', 'held_by', 'payment_account_id', 'transfer_bank', 'transfer_account_number', 'transfer_account_name', 'transfer_proof_path'])]
#[Hidden(['transfer_proof_path'])]
#[Appends(['has_transfer_proof'])]
class Payment extends Model
{
    protected function casts(): array
    {
        return [
            'amount' => 'float',
            'is_history' => 'boolean',
            'paid_at' => 'datetime',
            'deposited_at' => 'datetime',
        ];
    }

    /** Methods by which money can sit with a collector: cash in hand, or a transfer to their own account. */
    public const HELD_METHODS = ['cash', 'transfer'];

    /** Where the money sits: with the collector (to be handed in) or already with the admin. */
    public const HELD_BY_COLLECTOR = 'collector';

    public const HELD_BY_ADMIN = 'admin';

    /** Private disk: a proof shows bank account details. */
    public const PROOF_DISK = 'local';

    public const PROOF_FOLDER = 'payment-proofs';

    /**
     * Money a collector received (cash, or a client's transfer to the
     * collector's own account) that the office hasn't received yet,
     * including what is in a setoran still waiting for verification. A
     * transfer straight to an admin account is not held by the collector.
     */
    #[Scope]
    protected function undepositedCash(Builder $query): void
    {
        $query->whereIn('payments.method', self::HELD_METHODS)
            ->whereNotNull('payments.collector_id')
            ->where('payments.held_by', self::HELD_BY_COLLECTOR)
            ->where('payments.is_history', false)
            ->whereNull('payments.deposited_at');
    }

    /**
     * Held money not yet put in any setoran: what a collector can still
     * deposit.
     */
    #[Scope]
    protected function availableToDeposit(Builder $query): void
    {
        $query->undepositedCash()->whereNull('payments.cash_deposit_id');
    }

    /** Whether the client's proof of transfer was kept; the file itself is served by its own route. */
    protected function hasTransferProof(): Attribute
    {
        return Attribute::get(fn (): bool => $this->transfer_proof_path !== null);
    }

    /**
     * @return BelongsTo<CashDeposit, $this>
     */
    public function cashDeposit(): BelongsTo
    {
        return $this->belongsTo(CashDeposit::class);
    }

    /**
     * @return BelongsTo<PaymentAccount, $this>
     */
    public function paymentAccount(): BelongsTo
    {
        return $this->belongsTo(PaymentAccount::class);
    }

    public function depositReceiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'deposit_received_by');
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function collector(): BelongsTo
    {
        return $this->belongsTo(User::class, 'collector_id');
    }
}
