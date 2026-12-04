<?php

namespace App\Http\Controllers\Network;

use App\Http\Controllers\Controller;
use App\Http\Requests\Network\StoreOdcRequest;
use App\Http\Requests\Network\UpdateOdcRequest;
use App\Models\Odc;
use App\Models\Olt;
use App\Services\PonCascadeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class OdcController extends Controller
{
    public function __construct(private readonly PonCascadeService $ponCascade) {}

    public function index(): Response
    {
        return Inertia::render('network/odcs/Index', [
            'odcs' => Odc::query()->with('olt')->orderBy('name')->get(),
            'olts' => Olt::query()->with('ponPorts')->orderBy('name')->get(['id', 'code', 'name']),
            'ponConfig' => [
                'splitterRatioOptions' => config('pon.splitter_ratio_options'),
                'splitterPlcOptions' => config('pon.splitter_plc_options'),
            ],
        ]);
    }

    public function store(StoreOdcRequest $request): RedirectResponse|JsonResponse
    {
        $odc = Odc::create([...$request->validated(), 'updated_by' => $request->user()->id]);
        $this->ponCascade->recalculateOdc($odc);
        $odc->refresh();

        if ($request->wantsJson()) {
            return response()->json(['success' => true, 'odc' => $odc]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'ODC berhasil ditambahkan.']);

        return to_route('network.odcs.index');
    }

    public function update(UpdateOdcRequest $request, Odc $odc): RedirectResponse|JsonResponse
    {
        $odc->update([...$request->validated(), 'updated_by' => $request->user()->id]);
        $this->ponCascade->recalculateOdc($odc);
        $odc->refresh();

        if ($request->wantsJson()) {
            return response()->json(['success' => true, 'odc' => $odc]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'ODC berhasil diperbarui.']);

        return to_route('network.odcs.index');
    }

    public function destroy(Request $request, Odc $odc): RedirectResponse|JsonResponse
    {
        if ($odc->odps()->exists()) {
            if ($request->wantsJson()) {
                return response()->json(['success' => false, 'message' => 'ODC tidak bisa dihapus karena masih memiliki ODP.'], 422);
            }

            Inertia::flash('toast', ['type' => 'error', 'message' => 'ODC tidak bisa dihapus karena masih memiliki ODP.']);

            return to_route('network.odcs.index');
        }

        if ($odc->childOdcs()->exists()) {
            if ($request->wantsJson()) {
                return response()->json(['success' => false, 'message' => 'ODC tidak bisa dihapus karena masih memiliki ODC turunan.'], 422);
            }

            Inertia::flash('toast', ['type' => 'error', 'message' => 'ODC tidak bisa dihapus karena masih memiliki ODC turunan.']);

            return to_route('network.odcs.index');
        }

        $odc->delete();

        if ($request->wantsJson()) {
            return response()->json(['success' => true]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'ODC berhasil dihapus.']);

        return to_route('network.odcs.index');
    }
}
