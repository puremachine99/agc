<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['client_id', 'period_month', 'period_year', 'amount', 'status', 'due_date', 'collect_on', 'paid_at', 'gateway_order_id', 'gateway_token'])]
class Invoice extends Model
{
    protected function casts(): array
    {
        return [
            'amount' => 'float',
            'due_date' => 'date:Y-m-d',
            'collect_on' => 'date:Y-m-d',
            'paid_at' => 'datetime',
        ];
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class)->withTrashed();
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /**
     * Failed visits to collect this bill, latest first.
     */
    public function collectionAttempts(): HasMany
    {
        return $this->hasMany(CollectionAttempt::class)->latest()->latest('id');
    }

    /**
     * The day this bill is planned to be collected: the day agreed after a
     * failed visit, otherwise its due date.
     */
    public function collectionDate(): ?CarbonInterface
    {
        return $this->collect_on ?? $this->due_date;
    }
}
