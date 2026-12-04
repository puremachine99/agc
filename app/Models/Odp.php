<?php

namespace App\Models;

use App\Models\Concerns\HasPowerMeasurements;
use App\Models\Concerns\HasSplitterChain;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['odc_id', 'parent_odp_id', 'code', 'name', 'latitude', 'longitude', 'diagram_x', 'diagram_y', 'capacity_ports', 'splitter_ratio', 'splitter_plc', 'splitters', 'feed_output', 'feeder_cable_m', 'connector_count', 'splice_count', 'input_db', 'output_db', 'next_db', 'splitter_powers', 'address', 'foto_link', 'notes', 'updated_by', 'status'])]
class Odp extends Model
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

    public function odc(): BelongsTo
    {
        return $this->belongsTo(Odc::class);
    }

    public function parentOdp(): BelongsTo
    {
        return $this->belongsTo(Odp::class, 'parent_odp_id');
    }

    public function childOdps(): HasMany
    {
        return $this->hasMany(Odp::class, 'parent_odp_id');
    }

    public function clients(): HasMany
    {
        return $this->hasMany(Client::class);
    }

    public function ports(): HasMany
    {
        return $this->hasMany(OdpPort::class);
    }

    /**
     * Ports are removed by the database cascade, which skips model events,
     * so clear their readings here.
     */
    protected static function booted(): void
    {
        static::deleting(function (Odp $odp) {
            PowerMeasurement::query()
                ->where('measurable_type', (new OdpPort)->getMorphClass())
                ->whereIn('measurable_id', $odp->ports()->select('id'))
                ->delete();
        });
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
