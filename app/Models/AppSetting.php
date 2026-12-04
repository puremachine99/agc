<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Application-wide key/value settings chosen by the owner (e.g. topology colors).
 */
#[Fillable(['key', 'value'])]
class AppSetting extends Model
{
    public const TOPOLOGY_COLORS = 'topology_colors';

    /** @var array{olt: string, jb: string, odc: string, odp: string, client: string} */
    public const DEFAULT_TOPOLOGY_COLORS = [
        'olt' => '#8b5cf6',
        'jb' => '#f59e0b',
        'odc' => '#d946ef',
        'odp' => '#06b6d4',
        'client' => '#3b82f6',
    ];

    protected function casts(): array
    {
        return [
            'value' => 'array',
        ];
    }

    public static function getValue(string $key, mixed $default = null): mixed
    {
        return static::query()->where('key', $key)->first()?->value ?? $default;
    }

    public static function setValue(string $key, mixed $value): void
    {
        static::query()->updateOrCreate(['key' => $key], ['value' => $value]);
    }

    /**
     * Node colors for the topology diagram, falling back to the defaults.
     *
     * @return array{olt: string, odc: string, odp: string, client: string}
     */
    public static function topologyColors(): array
    {
        $saved = static::getValue(self::TOPOLOGY_COLORS, []);

        return [...self::DEFAULT_TOPOLOGY_COLORS, ...array_intersect_key(is_array($saved) ? $saved : [], self::DEFAULT_TOPOLOGY_COLORS)];
    }
}
