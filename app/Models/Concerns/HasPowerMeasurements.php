<?php

namespace App\Models\Concerns;

use App\Models\PowerMeasurement;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * Field OPM readings attached to an ODC, ODP or ODP port. Readings are
 * removed together with their node (polymorphic rows have no foreign key).
 */
trait HasPowerMeasurements
{
    public static function bootHasPowerMeasurements(): void
    {
        static::deleting(function (self $model) {
            $model->measurements()->delete();
        });
    }

    public function measurements(): MorphMany
    {
        return $this->morphMany(PowerMeasurement::class, 'measurable')
            ->latest('measured_at')
            ->latest('id');
    }
}
