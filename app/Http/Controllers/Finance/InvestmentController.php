<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Models\BandwidthSource;
use App\Models\Client;
use App\Models\Material;
use App\Services\ClientInvestmentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Inertia\Response;

class InvestmentController extends Controller
{
    public function index(ClientInvestmentService $investment): Response
    {
        return Inertia::render('finance/Investasi', [
            ...$investment->report(),
            'materialList' => Material::query()->orderBy('name')->get(['id', 'name', 'unit_cost', 'quantity_per_client', 'is_active']),
            'bandwidthSourceList' => Schema::hasTable('bandwidth_sources')
                ? BandwidthSource::query()->orderBy('name')->get(['id', 'name', 'ip_prefix', 'cost_type', 'cost', 'is_active'])
                : [],
        ]);
    }

    public function storeMaterial(Request $request): RedirectResponse
    {
        Material::create($this->validated($request));

        return back()->with('success', 'Material ditambahkan.');
    }

    public function updateMaterial(Request $request, Material $material): RedirectResponse
    {
        $material->update($this->validated($request));

        return back()->with('success', 'Material diperbarui.');
    }

    public function destroyMaterial(Material $material): RedirectResponse
    {
        $material->delete();

        return back()->with('success', 'Material dihapus.');
    }

    public function storeBandwidthSource(Request $request): RedirectResponse
    {
        BandwidthSource::create($this->validatedBandwidthSource($request));

        return back()->with('success', 'Sumber BW ditambahkan.');
    }

    public function updateBandwidthSource(Request $request, BandwidthSource $bandwidthSource): RedirectResponse
    {
        $bandwidthSource->update($this->validatedBandwidthSource($request));

        return back()->with('success', 'Sumber BW diperbarui.');
    }

    /**
     * Pin one client to a bandwidth source, or clear it to match by IP again.
     */
    public function updateClientBandwidthSource(Request $request, Client $client): RedirectResponse
    {
        $data = $request->validate([
            'bandwidth_source_id' => ['nullable', 'integer', 'exists:bandwidth_sources,id'],
        ]);

        $client->update(['bandwidth_source_id' => $data['bandwidth_source_id'] ?? null]);

        return back()->with('success', 'Sumber BW client diperbarui.');
    }

    public function destroyBandwidthSource(BandwidthSource $bandwidthSource): RedirectResponse
    {
        $bandwidthSource->delete();

        return back()->with('success', 'Sumber BW dihapus.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validatedBandwidthSource(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'ip_prefix' => ['required', 'string', 'max:30', 'regex:/^\d{1,3}(\.\d{1,3}){0,3}\.?$/'],
            'cost_type' => ['required', 'in:'.BandwidthSource::TYPE_FIXED.','.BandwidthSource::TYPE_PER_IP],
            'cost' => ['required', 'numeric', 'min:0', 'max:999999999'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'unit_cost' => ['required', 'numeric', 'min:0', 'max:999999999'],
            'quantity_per_client' => ['required', 'numeric', 'min:0', 'max:9999'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
    }
}
