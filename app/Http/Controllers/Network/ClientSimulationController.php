<?php

namespace App\Http\Controllers\Network;

use App\Http\Controllers\Controller;
use App\Http\Requests\Network\SimulateClientRequest;
use App\Models\Odp;
use App\Services\PonCalculator;
use App\Services\PonCascadeService;
use Illuminate\Http\JsonResponse;

/**
 * "What if a client were connected to port N with X m of drop cable?" —
 * estimates the power at the ONT without saving anything.
 */
class ClientSimulationController extends Controller
{
    public function __construct(private readonly PonCascadeService $ponCascade) {}

    public function __invoke(SimulateClientRequest $request, Odp $odp): JsonResponse
    {
        $portNumber = (int) $request->validated('port_number');
        $cableM = $request->validated('cable_m');

        $power = $this->ponCascade->clientPower($odp, $portNumber, $cableM !== null ? (float) $cableM : null);

        return response()->json([
            'port_number' => $portNumber,
            'occupied' => $odp->ports()->where('port_number', $portNumber)->exists(),
            ...$power,
            'status' => PonCalculator::powerStatus($power['final_power_db']),
        ]);
    }
}
