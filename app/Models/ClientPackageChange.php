<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['client_id', 'old_package_id', 'old_price', 'new_package_id', 'new_price', 'effective_month', 'effective_year', 'changed_by', 'note'])]
class ClientPackageChange extends Model
{
    protected function casts(): array
    {
        return [
            'old_price' => 'float',
            'new_price' => 'float',
            'effective_month' => 'integer',
            'effective_year' => 'integer',
        ];
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class)->withTrashed();
    }

    public function oldPackage(): BelongsTo
    {
        return $this->belongsTo(Package::class, 'old_package_id');
    }

    public function newPackage(): BelongsTo
    {
        return $this->belongsTo(Package::class, 'new_package_id');
    }

    public function changedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }
}
