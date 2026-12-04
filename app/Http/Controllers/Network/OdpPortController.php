<?php

namespace App\Http\Controllers\Network;

use App\Http\Controllers\Controller;
use App\Http\Requests\Network\StoreOdpPortRequest;
use App\Http\Requests\Network\UpdateOdpPortRequest;
use App\Models\Odp;
use App\Models\OdpPort;
use App\Services\PonCascadeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class OdpPortController extends Controller
{
    public function __construct(private readonly PonCascadeService $ponCascade) {}

    public function store(StoreOdpPortRequest $request, Odp $odp): RedirectResponse|JsonResponse
    {
        $data = $request->safe()->except('foto');

        if ($request->hasFile('foto')) {
            $path = Storage::disk('google')->putFile('odp-ports', $request->file('foto'));
            $data['foto_link'] = Storage::disk('google')->url($path);
        }

        $port = $odp->ports()->create($data);
        $this->ponCascade->recalculatePort($port, $odp);
        $port->refresh();

        if ($request->wantsJson()) {
            return response()->json(['success' => true, 'port' => $port]);
        }

        return back();
    }

    public function update(UpdateOdpPortRequest $request, Odp $odp, OdpPort $port): RedirectResponse|JsonResponse
    {
        $data = $request->safe()->except('foto');

        if ($request->hasFile('foto')) {
            $path = Storage::disk('google')->putFile('odp-ports', $request->file('foto'));
            $data['foto_link'] = Storage::disk('google')->url($path);
        }

        $port->update($data);
        $this->ponCascade->recalculatePort($port, $odp);
        $port->refresh();

        if ($request->wantsJson()) {
            return response()->json(['success' => true, 'port' => $port]);
        }

        return back();
    }

    public function destroy(Request $request, Odp $odp, OdpPort $port): RedirectResponse|JsonResponse
    {
        $port->delete();

        if ($request->wantsJson()) {
            return response()->json(['success' => true]);
        }

        return back();
    }
}
