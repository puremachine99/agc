<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Desa/kelurahan — kode BPS sebagai primary key, diisi oleh IndonesiaRegionSeeder.
 */
class Village extends Model
{
    public $incrementing = false;

    public $timestamps = false;

    protected $keyType = 'string';

    public function district(): BelongsTo
    {
        return $this->belongsTo(District::class);
    }
}
