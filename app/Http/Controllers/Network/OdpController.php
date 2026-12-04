<?php

namespace App\Http\Controllers\Network;

use App\Http\Controllers\Controller;
use App\Http\Requests\Network\StoreOdpRequest;
use App\Http\Requests\Network\UpdateOdpRequest;
use App\Models\Odc;
use App\Models\Odp;
use App\Services\PonCascadeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class OdpController extends Controller
{
    public function __construct(private readonly PonCascadeService $ponCascade) {}

    public function index(): Response
    {
        return Inertia::render('network/odps/Index', [
            'odps' => Odp::query()->with('odc.olt')->withCount('clients')->orderBy('name')->get(),
            'odcs' => Odc::query()->orderBy('name')->get(['id', 'code', 'name']),
            'allOdps' => Odp::query()->orderBy('name')->get(['id', 'odc_id', 'code', 'name']),
            'ponConfig' => [
                'splitterRatioOptions' => config('pon.splitter_ratio_options'),
                'splitterPlcOptions' => config('pon.splitter_plc_options'),
            ],
        ]);
    }

    public function store(StoreOdpRequest $request): RedirectResponse|JsonResponse
    {
        $odp = Odp::create([...$request->validated(), 'updated_by' => $request->user()->id]);
        $this->ponCascade->recalculateOdpFromCurrentState($odp);
        $odp->refresh();

        if ($request->wantsJson()) {
            return response()->json(['success' => true, 'odp' => $odp]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'ODP berhasil ditambahkan.']);

        return to_route('network.odps.index');
    }

    public function update(UpdateOdpRequest $request, Odp $odp): RedirectResponse|JsonResponse
    {
        $odp->update([...$request->validated(), 'updated_by' => $request->user()->id]);
        $this->ponCascade->recalculateOdpFromCurrentState($odp);
        $odp->refresh();

        if ($request->wantsJson()) {
            return response()->json(['success' => true, 'odp' => $odp]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'ODP berhasil diperbarui.']);

        return to_route('network.odps.index');
    }

    public function destroy(Request $request, Odp $odp): RedirectResponse|JsonResponse
    {
        if ($odp->clients()->exists()) {
            if ($request->wantsJson()) {
                return response()->json(['success' => false, 'message' => 'ODP tidak bisa dihapus karena masih memiliki client.'], 422);
            }

            Inertia::flash('toast', ['type' => 'error', 'message' => 'ODP tidak bisa dihapus karena masih memiliki client.']);

            return to_route('network.odps.index');
        }

        $odp->delete();

        if ($request->wantsJson()) {
            return response()->json(['success' => true]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'ODP berhasil dihapus.']);

        return to_route('network.odps.index');
    }
}
