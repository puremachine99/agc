<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'speed_mbps', 'description', 'price', 'is_active'])]
class Package extends Model
{
    protected function casts(): array
    {
        return [
            'price' => 'float',
            'speed_mbps' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function clients(): HasMany
    {
        return $this->hasMany(Client::class);
    }

    /**
     * The sales whose pricelist this package is on. None means a general
     * package every sales can sell.
     */
    public function sales(): BelongsToMany
    {
        return $this->belongsToMany(Sales::class, 'package_sales');
    }

    /**
     * Packages a sales can sell: the general ones plus the sales' own
     * pricelist (and their upline's, so a sub-sales sells the team's prices).
     */
    #[Scope]
    protected function availableTo(Builder $query, ?Sales $sales): void
    {
        $query->where(function (Builder $query) use ($sales) {
            $query->whereDoesntHave('sales');

            if ($sales) {
                $query->orWhereHas('sales', fn (Builder $query) => $query
                    ->whereIn('sales.id', self::pricelistSalesIds($sales)));
            }
        });
    }

    public function isAvailableTo(?Sales $sales): bool
    {
        $ownerIds = $this->sales->modelKeys();

        return $ownerIds === []
            || ($sales && array_intersect($ownerIds, self::pricelistSalesIds($sales)) !== []);
    }

    /**
     * Whether only the given sales owns this package, so they may change it.
     */
    public function isSolelyOwnedBy(Sales $sales): bool
    {
        return $this->sales->modelKeys() === [$sales->id];
    }

    /**
     * @return list<int>
     */
    private static function pricelistSalesIds(Sales $sales): array
    {
        return array_values(array_filter([$sales->id, $sales->parent_sales_id]));
    }
}
