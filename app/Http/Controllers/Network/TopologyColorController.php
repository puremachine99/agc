<?php

namespace App\Http\Controllers\Network;

use App\Http\Controllers\Controller;
use App\Models\AppSetting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Saves the node colors (OLT/JB/ODC/ODP/Client) used on the topology diagram.
 */
class TopologyColorController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $hex = ['required', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'];

        $colors = $request->validate([
            'olt' => $hex,
            'jb' => ['sometimes', ...$hex],
            'odc' => $hex,
            'odp' => $hex,
            'client' => $hex,
        ]);

        AppSetting::setValue(AppSetting::TOPOLOGY_COLORS, array_map('strtolower', $colors));

        return response()->json(['colors' => AppSetting::topologyColors()]);
    }
}
