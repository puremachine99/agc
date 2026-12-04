<?php

namespace App\Http\Controllers\Network;

use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Models\JointBox;
use App\Models\Odc;
use App\Models\Odp;
use App\Models\Olt;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class TopologyPositionController extends Controller
{
    public function olt(Request $request, Olt $olt): JsonResponse
    {
        $olt->update($this->validatePosition($request));

        return response()->json(['success' => true]);
    }

    public function jointBox(Request $request, JointBox $jointBox): JsonResponse
    {
        $jointBox->update($this->validatePosition($request));

        return response()->json(['success' => true]);
    }

    public function odc(Request $request, Odc $odc): JsonResponse
    {
        $odc->update($this->validatePosition($request));

        return response()->json(['success' => true]);
    }

    public function odp(Request $request, Odp $odp): JsonResponse
    {
        $odp->update($this->validatePosition($request));

        return response()->json(['success' => true]);
    }

    public function client(Request $request, Client $client): JsonResponse
    {
        $client->update($this->validatePosition($request));

        return response()->json(['success' => true]);
    }

    /**
     * Forget every saved diagram position so the topology falls back to the
     * automatic tree layout.
     */
    public function reset(): JsonResponse
    {
        $cleared = ['diagram_x' => null, 'diagram_y' => null];

        DB::transaction(function () use ($cleared) {
            Olt::query()->whereNotNull('diagram_x')->update($cleared);
            JointBox::query()->whereNotNull('diagram_x')->update($cleared);
            Odc::query()->whereNotNull('diagram_x')->update($cleared);
            Odp::query()->whereNotNull('diagram_x')->update($cleared);
            Client::query()->whereNotNull('diagram_x')->update($cleared);
        });

        return response()->json(['success' => true]);
    }

    private function validatePosition(Request $request): array
    {
        return $request->validate([
            'diagram_x' => ['required', 'numeric'],
            'diagram_y' => ['required', 'numeric'],
        ]);
    }
}
