<?php

namespace App\Http\Controllers\Teknisi;

use App\Http\Controllers\Controller;
use App\Http\Requests\Teknisi\UpdateClientTechnicalRequest;
use App\Models\Client;
use App\Models\Odp;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class ClientTechnicalController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('teknisi/Clients', [
            'clients' => Client::query()
                ->where('status', 'active')
                ->with([
                    'package:id,name',
                    'odp:id,odc_id,code,name',
                    'odp.odc:id,olt_id,code,name',
                    'odp.odc.olt:id,code,name',
                ])
                ->orderBy('name')
                ->get(['id', 'name', 'phone', 'address', 'package_id', 'odp_id', 'router_ip']),
            'odpOptions' => Odp::query()
                ->with(['odc:id,olt_id,code,name', 'odc.olt:id,code,name'])
                ->withCount('clients')
                ->orderBy('name')
                ->get(['id', 'odc_id', 'code', 'name', 'capacity_ports']),
        ]);
    }

    public function update(UpdateClientTechnicalRequest $request, Client $client): RedirectResponse
    {
        $client->update($request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Info teknis client berhasil diperbarui.']);

        return to_route('teknisi.clients.index');
    }
}
