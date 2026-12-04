<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * A kind of expense, kept in the database so the admin can add their own.
 * Groups: `fixed` (monthly running costs), `per_client` (what one
 * installation or lent device cost, tied to a client) and `other`.
 *
 * @property string $key
 * @property string $name
 * @property 'fixed'|'per_client'|'other' $group
 */
#[Fillable(['key', 'name', 'group', 'is_active', 'sort_order'])]
class ExpenseCategory extends Model
{
    public const GROUPS = [
        'fixed' => 'Pengeluaran tetap',
        'per_client' => 'Per client',
        'other' => 'Lainnya',
    ];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    /**
     * Every category's label by key, inactive ones included so old expenses
     * still show their name.
     *
     * @return array<string, string>
     */
    public static function labels(): array
    {
        return self::query()->orderBy('sort_order')->orderBy('name')->pluck('name', 'key')->all();
    }

    /**
     * @return list<string>
     */
    public static function perClientKeys(): array
    {
        return self::query()->where('group', 'per_client')->pluck('key')->all();
    }
}
