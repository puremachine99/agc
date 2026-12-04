<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['olt_id', 'pon_number', 'is_active', 'output_power_dbm'])]
class OltPonPort extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'pon_number' => 'integer',
            'is_active' => 'boolean',
            'output_power_dbm' => 'float',
        ];
    }

    public function olt(): BelongsTo
    {
        return $this->belongsTo(Olt::class);
    }
}
