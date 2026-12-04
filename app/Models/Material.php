<?php

namespace App\Models;

use Database\Factories\MaterialFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Something every installed client uses up — a modem, an adaptor, a patch
 * cord. `quantity_per_client` of it is counted into each client's capital,
 * so 100 clients means 100 modems without booking them one by one.
 */
#[Fillable(['name', 'unit_cost', 'quantity_per_client', 'is_active'])]
class Material extends Model
{
    /** @use HasFactory<MaterialFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'unit_cost' => 'float',
            'quantity_per_client' => 'float',
            'is_active' => 'boolean',
        ];
    }

    public function costPerClient(): float
    {
        return round($this->unit_cost * $this->quantity_per_client, 2);
    }
}
