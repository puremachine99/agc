<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Provinsi — kode BPS sebagai primary key, diisi oleh IndonesiaRegionSeeder.
 */
class Province extends Model
{
    public $incrementing = false;

    public $timestamps = false;

    protected $keyType = 'string';

    public function regencies(): HasMany
    {
        return $this->hasMany(Regency::class);
    }
}
