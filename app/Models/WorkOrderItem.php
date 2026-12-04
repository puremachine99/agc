<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['work_order_id', 'damage_item_id', 'description', 'cost'])]
class WorkOrderItem extends Model
{
    protected function casts(): array
    {
        return [
            'cost' => 'float',
        ];
    }

    public function workOrder(): BelongsTo
    {
        return $this->belongsTo(WorkOrder::class);
    }

    public function damageItem(): BelongsTo
    {
        return $this->belongsTo(DamageItem::class);
    }
}
