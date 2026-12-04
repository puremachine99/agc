<?php

namespace App\Http\Controllers\Network;

use App\Http\Controllers\Controller;
use App\Http\Requests\Network\StoreOltPonPortRequest;
use App\Http\Requests\Network\UpdateOltPonPortRequest;
use App\Models\Olt;
use App\Models\OltPonPort;
use App\Services\PonCascadeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class OltPonPortController extends Controller
{
    public function __construct(private readonly PonCascadeService $ponCascade) {}

    public function store(StoreOltPonPortRequest $request, Olt $olt): RedirectResponse|JsonResponse
    {
        $ponPort = $olt->ponPorts()->create($request->validated());
        $this->ponCascade->recalculateOlt($olt->id);

        if ($request->wantsJson()) {
            return response()->json(['success' => true, 'ponPort' => $ponPort]);
        }

        return back();
    }

    public function update(UpdateOltPonPortRequest $request, Olt $olt, OltPonPort $ponPort): RedirectResponse|JsonResponse
    {
        $ponPort->update($request->validated());
        $this->ponCascade->recalculateOlt($olt->id);

        if ($request->wantsJson()) {
            return response()->json(['success' => true, 'ponPort' => $ponPort]);
        }

        return back();
    }

    public function destroy(Request $request, Olt $olt, OltPonPort $ponPort): RedirectResponse|JsonResponse
    {
        $ponPort->delete();
        $this->ponCascade->recalculateOlt($olt->id);

        if ($request->wantsJson()) {
            return response()->json(['success' => true]);
        }

        return back();
    }
}
