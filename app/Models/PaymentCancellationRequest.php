<?php

namespace App\Models;

use Database\Factories\PaymentCancellationRequestFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A collector/sales asking the office to cancel a payment they recorded by
 * mistake. An admin approves it (the payment is deleted with everything it
 * settled) or rejects it with a note.
 *
 * @property int $id
 * @property int|null $payment_id
 * @property int|null $requested_by
 * @property string $reason
 * @property array{client: string, period_month: int|null, period_year: int|null, method: string, amount: float, paid_at: string, collector: string|null, deposit_status: string} $snapshot
 * @property 'pending'|'approved'|'rejected' $status
 * @property int|null $reviewed_by
 * @property Carbon|null $reviewed_at
 * @property string|null $review_note
 * @property Carbon $created_at
 */
#[Fillable(['payment_id', 'requested_by', 'reason', 'snapshot', 'status', 'reviewed_by', 'reviewed_at', 'review_note'])]
class PaymentCancellationRequest extends Model
{
    /** @use HasFactory<PaymentCancellationRequestFactory> */
    use HasFactory;

    public const PENDING = 'pending';

    public const APPROVED = 'approved';

    public const REJECTED = 'rejected';

    protected function casts(): array
    {
        return [
            'snapshot' => 'array',
            'reviewed_at' => 'datetime',
        ];
    }

    public function isPending(): bool
    {
        return $this->status === self::PENDING;
    }

    /**
     * @return BelongsTo<Payment, $this>
     */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
