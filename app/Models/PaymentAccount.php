<?php

namespace App\Models;

use Database\Factories\PaymentAccountFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A bank account a client can transfer into. An admin account means the money
 * is already with the office; a collector account means the collector holds it
 * until they hand it in.
 *
 * @property 'admin'|'collector' $owner_type
 */
#[Fillable(['owner_type', 'user_id', 'bank', 'account_number', 'account_name', 'is_active'])]
class PaymentAccount extends Model
{
    /** @use HasFactory<PaymentAccountFactory> */
    use HasFactory;

    public const OWNER_ADMIN = 'admin';

    public const OWNER_COLLECTOR = 'collector';

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    /**
     * Active accounts a user may pick: the office's, plus their own.
     */
    #[Scope]
    protected function usableBy(Builder $query, User $user): void
    {
        $query->where('is_active', true)->where(fn (Builder $query) => $query
            ->where('owner_type', self::OWNER_ADMIN)
            ->orWhere(fn (Builder $query) => $query
                ->where('owner_type', self::OWNER_COLLECTOR)
                ->where('user_id', $user->id)));
    }

    /**
     * Where the money sits once a client transfers into this account.
     */
    public function heldBy(): string
    {
        return $this->owner_type === self::OWNER_ADMIN ? Payment::HELD_BY_ADMIN : Payment::HELD_BY_COLLECTOR;
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
