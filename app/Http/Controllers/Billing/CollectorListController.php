<?php

namespace App\Http\Controllers\Billing;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreCollectorListRequest;
use App\Http\Requests\SyncCollectorListClientsRequest;
use App\Http\Requests\UpdateCollectorListRequest;
use App\Models\Client;
use App\Models\CollectorList;
use App\Models\Sales;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class CollectorListController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('billing/CollectorLists', [
            'lists' => CollectorList::query()
                ->withCount('clients')
                ->with('collector:id,name')
                ->orderBy('name')
                ->get(),
            'clients' => Client::query()
                ->with('sales:id,name')
                ->orderBy('name')
                ->get(['id', 'name', 'sales_id', 'collector_list_id']),
            // Only users with the collector role, plus whoever already holds
            // a list so editing it never hides its current collector.
            'collectorOptions' => User::query()
                ->where(fn ($query) => $query
                    ->collectors()
                    ->orWhereIn('id', CollectorList::query()->whereNotNull('collector_id')->select('collector_id')))
                ->orderBy('name')
                ->get(['id', 'name', 'roles']),
            'salesOptions' => Sales::query()->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(StoreCollectorListRequest $request): RedirectResponse
    {
        CollectorList::create($request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Rute berhasil dibuat.']);

        return back();
    }

    public function update(UpdateCollectorListRequest $request, CollectorList $collectorList): RedirectResponse
    {
        $collectorList->update($request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Rute berhasil diperbarui.']);

        return back();
    }

    public function destroy(CollectorList $collectorList): RedirectResponse
    {
        $collectorList->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Rute berhasil dihapus.']);

        return back();
    }

    public function syncClients(SyncCollectorListClientsRequest $request, CollectorList $collectorList): RedirectResponse
    {
        $clientIds = $request->validated('client_ids')
            ?? Client::query()->where('sales_id', $request->validated('sales_id'))->pluck('id');

        $added = Client::query()
            ->whereIn('id', $clientIds)
            ->whereNull('collector_list_id')
            ->update(['collector_list_id' => $collectorList->id]);

        $skipped = count($clientIds) - $added;

        Inertia::flash('toast', $skipped > 0
            ? ['type' => 'warning', 'message' => "{$added} client ditambahkan, {$skipped} dilewati karena sudah masuk list lain. Keluarkan dulu dari list asalnya."]
            : ['type' => 'success', 'message' => 'Client berhasil ditambahkan ke list.']);

        return back();
    }

    public function removeClient(CollectorList $collectorList, Client $client): RedirectResponse
    {
        abort_if($client->collector_list_id !== $collectorList->id, 404);

        $client->update(['collector_list_id' => null]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Client dikeluarkan dari list.']);

        return back();
    }
}
