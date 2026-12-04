<?php

namespace App\Http\Controllers\Network;

use App\Http\Controllers\Controller;
use App\Models\AppSetting;
use App\Models\JointBox;
use App\Models\Olt;
use App\Services\PonCalculator;
use Illuminate\Database\Eloquent\Collection;
use Inertia\Inertia;
use Inertia\Response;

class TopologyController extends Controller
{
    /** Field readings shown per node in the detail panel (newest first). */
    private const MEASUREMENT_HISTORY = 5;

    public function index(): Response
    {
        return Inertia::render('network/Topology', [
            'olts' => $this->olts(),
            'ponConfig' => PonCalculator::frontendConfig(),
            'typeColors' => AppSetting::topologyColors(),
            'jointBoxConfig' => [
                'coreCounts' => JointBox::CORE_COUNTS,
                'fiberColors' => JointBox::FIBER_COLORS,
            ],
        ]);
    }

    /** @return Collection<int, Olt> */
    private function olts(): Collection
    {
        return Olt::query()
            ->with([
                'ponPorts' => fn ($query) => $query->orderBy('pon_number'),
                'updatedBy:id,name',
                'odcs' => fn ($query) => $query->orderBy('name'),
                'odcs.updatedBy:id,name',
                'odcs.jointBox.updatedBy:id,name',
                'odcs.odps' => fn ($query) => $query->orderBy('name'),
                'odcs.odps.updatedBy:id,name',
                'odcs.odps.clients' => fn ($query) => $query
                    ->select(['id', 'name', 'odp_id', 'package_id', 'router_ip', 'modem_sn', 'status', 'latitude', 'longitude', 'diagram_x', 'diagram_y'])
                    ->orderBy('name'),
                'odcs.odps.clients.package:id,name',
                'odcs.odps.ports' => fn ($query) => $query->orderBy('port_number'),
                'odcs.measurements' => fn ($query) => $query->limit(self::MEASUREMENT_HISTORY),
                'odcs.measurements.measuredBy:id,name',
                'odcs.odps.measurements' => fn ($query) => $query->limit(self::MEASUREMENT_HISTORY),
                'odcs.odps.measurements.measuredBy:id,name',
                'odcs.odps.ports.measurements' => fn ($query) => $query->limit(self::MEASUREMENT_HISTORY),
                'odcs.odps.ports.measurements.measuredBy:id,name',
            ])
            ->orderBy('name')
            ->get(['id', 'code', 'name', 'status', 'address', 'notes', 'updated_by', 'updated_at', 'latitude', 'longitude', 'diagram_x', 'diagram_y']);
    }
}
