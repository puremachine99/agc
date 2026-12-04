<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A visit to collect a bill that did not end in payment, with the reason and
 * the day the collector agreed with the client to come back.
 */
#[Fillable(['invoice_id', 'collector_id', 'note', 'next_visit_on'])]
class CollectionAttempt extends Model
{
    protected function casts(): array
    {
        return [
            'next_visit_on' => 'date:Y-m-d',
        ];
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function collector(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
