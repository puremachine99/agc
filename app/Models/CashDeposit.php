<?php

namespace App\Models;

use Database\Factories\CashDepositFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A setoran: money a collector handed over to the office for a set of the
 * payments they took. A transfer carries a proof image and waits for an
 * admin to verify it; cash received in person is approved on the spot.
 *
 * @property int $id
 * @property int|null $collector_id
 * @property 'transfer'|'cash' $method
 * @property float $amount
 * @property int $payments_count
 * @property string|null $proof_path
 * @property string|null $notes
 * @property 'pending'|'approved'|'rejected' $status
 * @property int|null $reviewed_by
 * @property Carbon|null $reviewed_at
 * @property string|null $review_note
 * @property Carbon $created_at
 */
#[Fillable(['collector_id', 'method', 'amount', 'payments_count', 'proof_path', 'notes', 'status', 'reviewed_by', 'reviewed_at', 'review_note'])]
class CashDeposit extends Model
{
    /** @use HasFactory<CashDepositFactory> */
    use HasFactory;

    public const PENDING = 'pending';

    public const APPROVED = 'approved';

    public const REJECTED = 'rejected';

    /** Private disk: a proof shows bank account details. */
    public const PROOF_DISK = 'local';

    protected function casts(): array
    {
        return [
            'amount' => 'float',
            'payments_count' => 'integer',
            'reviewed_at' => 'datetime',
        ];
    }

    public function isPending(): bool
    {
        return $this->status === self::PENDING;
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function collector(): BelongsTo
    {
        return $this->belongsTo(User::class, 'collector_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /**
     * @return HasMany<Payment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }
}
