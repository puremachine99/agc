<?php

namespace App\Http\Controllers\Network;

use App\Http\Controllers\Controller;
use App\Http\Requests\Network\StorePowerMeasurementRequest;
use App\Models\Odc;
use App\Models\Odp;
use App\Models\OdpPort;
use App\Models\PowerMeasurement;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;

/**
 * Records field OPM readings for ODCs, ODPs and ODP ports (client drops).
 */
class PowerMeasurementController extends Controller
{
    public function storeForOdc(StorePowerMeasurementRequest $request, Odc $odc): JsonResponse
    {
        return $this->store($request, $odc);
    }

    public function storeForOdp(StorePowerMeasurementRequest $request, Odp $odp): JsonResponse
    {
        return $this->store($request, $odp);
    }

    public function storeForPort(StorePowerMeasurementRequest $request, OdpPort $port): JsonResponse
    {
        return $this->store($request, $port);
    }

    public function destroy(PowerMeasurement $measurement): JsonResponse
    {
        $measurement->delete();

        return response()->json(['success' => true]);
    }

    /**
     * @param  Odc|Odp|OdpPort  $measurable
     */
    private function store(StorePowerMeasurementRequest $request, Model $measurable): JsonResponse
    {
        $measurement = $measurable->measurements()->create([
            ...$request->safe()->only(['power_dbm', 'wavelength_nm', 'notes']),
            'measured_at' => $request->validated('measured_at') ?? now(),
            'measured_by' => $request->user()->id,
        ]);

        return response()->json([
            'success' => true,
            'measurement' => $measurement->load('measuredBy:id,name'),
        ], 201);
    }
}
