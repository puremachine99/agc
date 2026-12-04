<?php

namespace App\Models;

use App\Models\Concerns\HasPowerMeasurements;
use App\Models\Concerns\HasSplitterChain;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable(['olt_id', 'parent_odc_id', 'pon_port', 'code', 'name', 'latitude', 'longitude', 'diagram_x', 'diagram_y', 'capacity_ports', 'splitter_ratio', 'splitter_plc', 'splitters', 'feed_output', 'feeder_cable_m', 'connector_count', 'splice_count', 'input_db', 'output_db', 'next_db', 'splitter_powers', 'address', 'foto_link', 'notes', 'updated_by', 'status'])]
class Odc extends Model
{
    use HasFactory, HasPowerMeasurements, HasSplitterChain;

    protected function casts(): array
    {
        return [
            'latitude' => 'float',
            'longitude' => 'float',
            'diagram_x' => 'float',
            'diagram_y' => 'float',
            'capacity_ports' => 'integer',
            'pon_port' => 'integer',
            'input_db' => 'float',
            'output_db' => 'float',
            'next_db' => 'float',
            'splitters' => 'array',
            'splitter_powers' => 'array',
            'feeder_cable_m' => 'float',
            'connector_count' => 'integer',
            'splice_count' => 'integer',
        ];
    }

    public function olt(): BelongsTo
    {
        return $this->belongsTo(Olt::class);
    }

    public function odps(): HasMany
    {
        return $this->hasMany(Odp::class);
    }

    public function parentOdc(): BelongsTo
    {
        return $this->belongsTo(Odc::class, 'parent_odc_id');
    }

    public function childOdcs(): HasMany
    {
        return $this->hasMany(Odc::class, 'parent_odc_id');
    }

    public function jointBox(): HasOne
    {
        return $this->hasOne(JointBox::class);
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
