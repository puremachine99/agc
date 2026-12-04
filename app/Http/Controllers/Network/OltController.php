<?php

namespace App\Http\Controllers\Network;

use App\Http\Controllers\Controller;
use App\Http\Requests\Network\StoreOltRequest;
use App\Http\Requests\Network\UpdateOltRequest;
use App\Models\Olt;
use App\Services\PonCascadeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class OltController extends Controller
{
    public function __construct(private readonly PonCascadeService $ponCascade) {}

    public function index(): Response
    {
        return Inertia::render('network/olts/Index', [
            'olts' => Olt::query()->with('ponPorts')->orderBy('name')->get(),
        ]);
    }

    public function store(StoreOltRequest $request): RedirectResponse|JsonResponse
    {
        $olt = DB::transaction(function () use ($request): Olt {
            $olt = Olt::create([...$request->safe()->except('pon_ports'), 'updated_by' => $request->user()->id]);
            $this->syncPonPorts($olt, $request->validated('pon_ports'));

            return $olt;
        });

        if ($request->wantsJson()) {
            return response()->json(['success' => true, 'olt' => $olt]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'OLT berhasil ditambahkan.']);

        return to_route('network.olts.index');
    }

    public function update(UpdateOltRequest $request, Olt $olt): RedirectResponse|JsonResponse
    {
        DB::transaction(function () use ($request, $olt): void {
            $olt->update([...$request->safe()->except('pon_ports'), 'updated_by' => $request->user()->id]);
            $this->syncPonPorts($olt, $request->validated('pon_ports'));
        });

        if ($request->wantsJson()) {
            return response()->json(['success' => true, 'olt' => $olt]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'OLT berhasil diperbarui.']);

        return to_route('network.olts.index');
    }

    public function destroy(Request $request, Olt $olt): RedirectResponse|JsonResponse
    {
        if ($olt->odcs()->exists()) {
            if ($request->wantsJson()) {
                return response()->json(['success' => false, 'message' => 'OLT tidak bisa dihapus karena masih memiliki ODC.'], 422);
            }

            Inertia::flash('toast', ['type' => 'error', 'message' => 'OLT tidak bisa dihapus karena masih memiliki ODC.']);

            return to_route('network.olts.index');
        }

        $olt->delete();

        if ($request->wantsJson()) {
            return response()->json(['success' => true]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'OLT berhasil dihapus.']);

        return to_route('network.olts.index');
    }

    /**
     * Make the OLT's PON list match the form: row N is PON N, PONs past the
     * new count are removed. Null leaves the PON list untouched.
     *
     * @param  list<array{is_active: bool|string|int, output_power_dbm?: float|string|null}>|null  $ponPorts
     */
    private function syncPonPorts(Olt $olt, ?array $ponPorts): void
    {
        if ($ponPorts === null) {
            return;
        }

        foreach (array_values($ponPorts) as $index => $ponPort) {
            $isActive = filter_var($ponPort['is_active'], FILTER_VALIDATE_BOOLEAN);
            $power = $ponPort['output_power_dbm'] ?? null;

            $olt->ponPorts()->updateOrCreate(
                ['pon_number' => $index + 1],
                [
                    'is_active' => $isActive,
                    'output_power_dbm' => $isActive && $power !== null && $power !== '' ? (float) $power : null,
                ],
            );
        }

        $olt->ponPorts()->where('pon_number', '>', count($ponPorts))->delete();

        $this->ponCascade->recalculateOlt($olt->id);
    }
}
