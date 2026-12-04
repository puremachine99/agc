<?php

namespace App\Models;

use App\Models\Concerns\HasPowerMeasurements;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'odp_id',
    'port_number',
    'client_id',
    'label',
    'client_address',
    'latitude',
    'longitude',
    'foto_link',
    'cable_brought_m',
    'cable_remaining_m',
    'cable_used_m',
    'splice_notes',
    'cable_loss_db',
    'final_power_db',
])]
class OdpPort extends Model
{
    use HasPowerMeasurements;

    protected function casts(): array
    {
        return [
            'latitude' => 'float',
            'longitude' => 'float',
            'cable_brought_m' => 'float',
            'cable_remaining_m' => 'float',
            'cable_used_m' => 'float',
            'cable_loss_db' => 'float',
            'final_power_db' => 'float',
        ];
    }

    public function odp(): BelongsTo
    {
        return $this->belongsTo(Odp::class);
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class)->withTrashed();
    }
}
