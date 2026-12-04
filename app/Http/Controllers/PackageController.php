<?php

namespace App\Http\Controllers;

use App\Http\Requests\StorePackageRequest;
use App\Http\Requests\UpdatePackageRequest;
use App\Models\Package;
use App\Models\Sales;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class PackageController extends Controller
{
    public function index(Request $request): Response
    {
        $managesAllPricelists = $request->user()->can('packages.manage_all');
        $ownSales = $managesAllPricelists ? null : $request->user()->sales;

        return Inertia::render('packages/Index', [
            'packages' => Package::query()
                ->when(! $managesAllPricelists, fn ($query) => $query->availableTo($ownSales))
                ->with(['sales' => fn ($query) => $query->select(['sales.id', 'sales.name'])->orderBy('sales.name')])
                // Someone managing only their own pricelist sees how many of
                // *their* clients use each package, not every sales' clients.
                ->withCount(['clients' => fn ($query) => $query
                    ->when(! $managesAllPricelists, fn ($query) => $query->where('sales_id', $ownSales?->id))])
                ->orderBy('name')
                ->get(['id', 'name', 'speed_mbps', 'description', 'price', 'is_active'])
                ->map(fn (Package $package): array => [
                    ...$package->only(['id', 'name', 'speed_mbps', 'description', 'price', 'is_active', 'clients_count']),
                    'sales' => $package->sales->map->only(['id', 'name'])->values(),
                ]),
            // A user whose sales role was removed keeps an inactive sales
            // profile; they are not a sales anymore, so not offered here.
            'salesOptions' => $managesAllPricelists
                ? Sales::query()->where('status', 'active')->orderBy('name')->get(['id', 'name'])
                : [],
            'ownSalesId' => $ownSales?->id,
        ]);
    }

    public function store(StorePackageRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $ownSales = $this->ownSales($request);

        DB::transaction(function () use ($data, $ownSales) {
            $package = Package::create(Arr::except($data, 'sales_ids'));
            $package->sales()->sync($ownSales ? [$ownSales->id] : ($data['sales_ids'] ?? []));
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Paket berhasil ditambahkan.']);

        return to_route('packages.index');
    }

    public function update(UpdatePackageRequest $request, Package $package): RedirectResponse
    {
        $data = $request->validated();
        $ownSales = $this->ownSales($request);

        if ($ownSales) {
            abort_unless($package->isSolelyOwnedBy($ownSales), 403, 'Anda hanya bisa mengubah paket milik Anda sendiri. Paket bersama hanya bisa diubah admin.');
        }

        DB::transaction(function () use ($package, $data, $ownSales) {
            $package->update(Arr::except($data, 'sales_ids'));
            $package->sales()->sync($ownSales ? [$ownSales->id] : ($data['sales_ids'] ?? []));
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Paket berhasil diperbarui.']);

        return to_route('packages.index');
    }

    public function destroy(Request $request, Package $package): RedirectResponse
    {
        $ownSales = $this->ownSales($request);

        abort_if($ownSales && ! $package->isSolelyOwnedBy($ownSales), 403, 'Anda hanya bisa menghapus paket milik Anda sendiri. Paket bersama hanya bisa dihapus admin.');

        if ($package->clients()->exists()) {
            Inertia::flash('toast', ['type' => 'error', 'message' => 'Paket tidak bisa dihapus karena masih dipakai oleh client.']);

            return to_route('packages.index');
        }

        $package->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Paket berhasil dihapus.']);

        return to_route('packages.index');
    }

    /**
     * The sales profile whose own pricelist the user manages, or null when
     * they may manage every sales' pricelist.
     */
    private function ownSales(Request $request): ?Sales
    {
        $user = $request->user();

        if ($user->can('packages.manage_all')) {
            return null;
        }

        abort_if(! $user->sales, 403, 'Akun Anda tidak terhubung ke profil sales manapun.');

        return $user->sales;
    }
}
