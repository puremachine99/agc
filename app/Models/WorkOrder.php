<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable(['client_id', 'teknisi_id', 'partner_teknisi_id', 'type', 'status', 'scheduled_at', 'completed_at', 'notes', 'review_note', 'reviewed_by', 'reviewed_at', 'planned_cable_m', 'labor_cost', 'route_latitude', 'route_longitude', 'route_note', 'total_cost'])]
class WorkOrder extends Model
{
    public const TYPES = ['maintenance', 'psb', 'jaringan'];

    protected function casts(): array
    {
        return [
            'scheduled_at' => 'datetime',
            'completed_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'total_cost' => 'float',
            'labor_cost' => 'float',
            'route_latitude' => 'float',
            'route_longitude' => 'float',
            'planned_cable_m' => 'float',
        ];
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class)->withTrashed();
    }

    public function teknisi(): BelongsTo
    {
        return $this->belongsTo(Teknisi::class);
    }

    public function partnerTeknisi(): BelongsTo
    {
        return $this->belongsTo(Teknisi::class, 'partner_teknisi_id');
    }

    /**
     * Work orders a teknisi is on, either as the main teknisi or the partner.
     */
    #[Scope]
    protected function assignedTo(Builder $query, Teknisi $teknisi): void
    {
        $query->where(fn (Builder $query) => $query
            ->where('teknisi_id', $teknisi->id)
            ->orWhere('partner_teknisi_id', $teknisi->id));
    }

    public function isAssignedTo(Teknisi $teknisi): bool
    {
        return in_array($teknisi->id, [$this->teknisi_id, $this->partner_teknisi_id], true);
    }

    public function detail(): HasOne
    {
        return $this->hasOne(WorkOrderDetail::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(WorkOrderItem::class);
    }

    /**
     * The job's labour cost as the admin entered it: a freelance teknisi's
     * fee or an own teknisi's overtime. No more fixed tariffs; materials are
     * booked to Finance separately.
     */
    public function calculateTotalCost(): float
    {
        return round((float) ($this->labor_cost ?? 0), 2);
    }
}
