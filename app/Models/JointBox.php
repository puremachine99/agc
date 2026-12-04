<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Joint box on the feeder cable running into an ODC. Only records the cable's
 * core count and colors so a teknisi can trace the splices when troubleshooting.
 */
#[Fillable(['odc_id', 'code', 'name', 'core_count', 'cable_color', 'core_colors', 'latitude', 'longitude', 'diagram_x', 'diagram_y', 'notes', 'updated_by'])]
class JointBox extends Model
{
    use HasFactory;

    /** @var list<int> */
    public const CORE_COUNTS = [1, 2, 4, 6, 8, 12, 24, 48, 96, 144];

    /**
     * Standard fiber color code (TIA-598), keyed by the stored value.
     *
     * @var array<string, array{label: string, hex: string}>
     */
    public const FIBER_COLORS = [
        'blue' => ['label' => 'Biru', 'hex' => '#2563eb'],
        'orange' => ['label' => 'Jingga', 'hex' => '#f97316'],
        'green' => ['label' => 'Hijau', 'hex' => '#16a34a'],
        'brown' => ['label' => 'Coklat', 'hex' => '#92400e'],
        'slate' => ['label' => 'Abu-abu', 'hex' => '#64748b'],
        'white' => ['label' => 'Putih', 'hex' => '#f8fafc'],
        'red' => ['label' => 'Merah', 'hex' => '#dc2626'],
        'black' => ['label' => 'Hitam', 'hex' => '#171717'],
        'yellow' => ['label' => 'Kuning', 'hex' => '#eab308'],
        'violet' => ['label' => 'Ungu', 'hex' => '#7c3aed'],
        'rose' => ['label' => 'Merah muda', 'hex' => '#ec4899'],
        'aqua' => ['label' => 'Tosca', 'hex' => '#06b6d4'],
    ];

    protected function casts(): array
    {
        return [
            'core_count' => 'integer',
            'core_colors' => 'array',
            'latitude' => 'float',
            'longitude' => 'float',
            'diagram_x' => 'float',
            'diagram_y' => 'float',
        ];
    }

    public function odc(): BelongsTo
    {
        return $this->belongsTo(Odc::class);
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
