<?php

namespace App\Models;

use Database\Factories\BandwidthSourceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Where a block of client IPs gets its bandwidth from. `fixed` is a monthly
 * bill split across the clients in the range (bought per Mbps); `per_ip` is
 * what each single IP costs per month.
 */
#[Fillable(['name', 'ip_prefix', 'cost_type', 'cost', 'is_active'])]
class BandwidthSource extends Model
{
    /** @use HasFactory<BandwidthSourceFactory> */
    use HasFactory;

    public const TYPE_FIXED = 'fixed';

    public const TYPE_PER_IP = 'per_ip';

    protected function casts(): array
    {
        return [
            'cost' => 'float',
            'is_active' => 'boolean',
        ];
    }

    /**
     * Whether a client IP falls inside this source's prefix (172.20.33 or
     * 172.20.33. both match 172.20.33.x, but not 172.20.330.x).
     */
    public function matches(?string $ip): bool
    {
        if ($ip === null || $ip === '') {
            return false;
        }

        $prefix = rtrim(trim($this->ip_prefix), '.').'.';

        return str_starts_with(trim($ip).'.', $prefix);
    }
}
