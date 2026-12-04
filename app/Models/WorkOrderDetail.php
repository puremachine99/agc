<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['work_order_id', 'odp_id', 'port_number', 'router_ip', 'modem_sn', 'previous_modem_sn', 'foto_link', 'power_redaman', 'distance_km', 'cable_used_m'])]
class WorkOrderDetail extends Model
{
    protected function casts(): array
    {
        return [
            'power_redaman' => 'float',
            'distance_km' => 'float',
            'cable_used_m' => 'float',
        ];
    }

    public function workOrder(): BelongsTo
    {
        return $this->belongsTo(WorkOrder::class);
    }

    public function odp(): BelongsTo
    {
        return $this->belongsTo(Odp::class);
    }
}
