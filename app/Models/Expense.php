<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['spent_at', 'category', 'client_id', 'work_order_id', 'amount', 'description', 'is_recurring', 'recurring_source_id', 'receipt_link', 'created_by'])]
class Expense extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'spent_at' => 'date:Y-m-d',
            'amount' => 'float',
            'is_recurring' => 'boolean',
        ];
    }

    /**
     * The client a per-client expense (installation material, lent device) belongs to.
     *
     * @return BelongsTo<Client, $this>
     */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class)->withTrashed();
    }

    /**
     * @return BelongsTo<WorkOrder, $this>
     */
    public function workOrder(): BelongsTo
    {
        return $this->belongsTo(WorkOrder::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
