<?php

namespace App\Models;

use Database\Factories\DamageItemFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * An admin-maintained option for a work order: a repair (maintenance) or a
 * piece of extra equipment the teknisi brings (maintenance and PSB). A modem
 * swap needs the new modem's serial number before the job can be finished.
 */
#[Fillable(['name', 'category', 'requires_modem_sn', 'expense_category', 'cost', 'is_active'])]
class DamageItem extends Model
{
    /** @use HasFactory<DamageItemFactory> */
    use HasFactory;

    public const CATEGORY_REPAIR = 'repair';

    public const CATEGORY_EQUIPMENT = 'equipment';

    protected function casts(): array
    {
        return [
            'requires_modem_sn' => 'boolean',
            'cost' => 'float',
            'is_active' => 'boolean',
        ];
    }

    public function workOrderItems(): HasMany
    {
        return $this->hasMany(WorkOrderItem::class);
    }
}
