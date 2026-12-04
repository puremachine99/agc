<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['code', 'name', 'latitude', 'longitude', 'diagram_x', 'diagram_y', 'address', 'notes', 'updated_by', 'status'])]
class Olt extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'latitude' => 'float',
            'longitude' => 'float',
            'diagram_x' => 'float',
            'diagram_y' => 'float',
        ];
    }

    public function odcs(): HasMany
    {
        return $this->hasMany(Odc::class);
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function ponPorts(): HasMany
    {
        return $this->hasMany(OltPonPort::class);
    }
}
