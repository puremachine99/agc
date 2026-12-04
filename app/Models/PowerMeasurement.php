<?php

namespace App\Models;

use Database\Factories\PowerMeasurementFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;

/**
 * A field OPM reading taken at an ODC, ODP or ODP port (client drop),
 * compared against the simulated power in the topology.
 *
 * @property int $id
 * @property string $measurable_type
 * @property int $measurable_id
 * @property float $power_dbm
 * @property int|null $wavelength_nm
 * @property Carbon $measured_at
 * @property int|null $measured_by
 * @property string|null $notes
 */
#[Fillable(['power_dbm', 'wavelength_nm', 'measured_at', 'measured_by', 'notes'])]
class PowerMeasurement extends Model
{
    /** @use HasFactory<PowerMeasurementFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'power_dbm' => 'float',
            'wavelength_nm' => 'integer',
            'measured_at' => 'datetime',
        ];
    }

    public function measurable(): MorphTo
    {
        return $this->morphTo();
    }

    public function measuredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'measured_by');
    }
}
