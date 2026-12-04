<?php

namespace App\Services;

use App\Models\Client;
use App\Models\Odc;
use App\Models\Odp;
use Illuminate\Support\Collection;

/**
 * The single PON a client hangs off, as a tree for the teknisi: OLT, PON
 * port, its ODCs (with cascaded ODCs), their ODPs (with cascaded ODPs) and
 * every client on them. Only devices registered in the system appear. The
 * path down to the given client is marked so the diagram can highlight it.
 */
class PonDiagramService
{
    /**
     * @return array{olt: array{id: int, code: string, name: string}|null, pon_port: int|null, odcs: list<array<string, mixed>>, client_id: int}|null
     *                                                                                                                                              Null when the client is not connected to an ODP under an ODC.
     */
    public function forClient(Client $client): ?array
    {
        $odp = $client->odp_id ? Odp::query()->find($client->odp_id) : null;
        $odc = $odp?->odc_id ? Odc::query()->find($odp->odc_id) : null;

        if (! $odp || ! $odc) {
            return null;
        }

        $root = $odc;
        $seen = [$root->id => true];

        while ($root->parent_odc_id && ! isset($seen[$root->parent_odc_id]) && ($parent = Odc::query()->find($root->parent_odc_id))) {
            $seen[$parent->id] = true;
            $root = $parent;
        }

        $olt = $root->olt()->first(['id', 'code', 'name']);

        $rootOdcs = $olt && $root->pon_port !== null
            ? Odc::query()->where('olt_id', $olt->id)->where('pon_port', $root->pon_port)->whereNull('parent_odc_id')->orderBy('code')->get()
            : collect([$root]);

        $allOdcs = $this->withDescendants($rootOdcs);
        $odps = Odp::query()->whereIn('odc_id', $allOdcs->pluck('id'))->orderBy('code')->get();
        $clients = Client::query()
            ->whereIn('odp_id', $odps->pluck('id'))
            ->orderBy('name')
            ->get(['id', 'name', 'status', 'odp_id'])
            ->groupBy('odp_id');

        $pathOdcIds = $this->odcPath($odc, $allOdcs);
        $pathOdpIds = $this->odpPath($odp, $odps);

        return [
            'olt' => $olt ? ['id' => $olt->id, 'code' => $olt->code, 'name' => $olt->name] : null,
            'pon_port' => $root->pon_port,
            'client_id' => $client->id,
            'odcs' => $rootOdcs
                ->map(fn (Odc $rootOdc) => $this->odcNode($rootOdc, $allOdcs, $odps, $clients, $pathOdcIds, $pathOdpIds))
                ->values()
                ->all(),
        ];
    }

    /**
     * @param  Collection<int, Odc>  $roots
     * @return Collection<int, Odc>
     */
    private function withDescendants(Collection $roots): Collection
    {
        $all = $roots->keyBy('id');
        $frontier = $roots->pluck('id');

        while ($frontier->isNotEmpty()) {
            $children = Odc::query()->whereIn('parent_odc_id', $frontier)->whereNotIn('id', $all->keys())->get();
            $all = $all->union($children->keyBy('id'));
            $frontier = $children->pluck('id');
        }

        return $all;
    }

    /**
     * @param  Collection<int, Odc>  $odcs
     * @return array<int, true>
     */
    private function odcPath(Odc $odc, Collection $odcs): array
    {
        $path = [];

        for ($node = $odc; $node && ! isset($path[$node->id]); $node = $odcs->get($node->parent_odc_id)) {
            $path[$node->id] = true;
        }

        return $path;
    }

    /**
     * @param  Collection<int, Odp>  $odps
     * @return array<int, true>
     */
    private function odpPath(Odp $odp, Collection $odps): array
    {
        $byId = $odps->keyBy('id');
        $path = [];

        for ($node = $odp; $node && ! isset($path[$node->id]); $node = $byId->get($node->parent_odp_id)) {
            $path[$node->id] = true;
        }

        return $path;
    }

    /**
     * @param  Collection<int, Odc>  $odcs
     * @param  Collection<int, Odp>  $odps
     * @param  Collection<int|string, Collection<int, Client>>  $clients
     * @param  array<int, true>  $pathOdcIds
     * @param  array<int, true>  $pathOdpIds
     * @return array<string, mixed>
     */
    private function odcNode(Odc $odc, Collection $odcs, Collection $odps, Collection $clients, array $pathOdcIds, array $pathOdpIds): array
    {
        $topOdps = $odps->where('odc_id', $odc->id)->filter(fn (Odp $odp) => $odp->parent_odp_id === null || ! $odps->contains('id', $odp->parent_odp_id));

        return [
            'id' => $odc->id,
            'code' => $odc->code,
            'name' => $odc->name,
            'output_db' => $odc->output_db,
            'on_path' => isset($pathOdcIds[$odc->id]),
            'odps' => $topOdps->map(fn (Odp $odp) => $this->odpNode($odp, $odps, $clients, $pathOdpIds))->values()->all(),
            'children' => $odcs->where('parent_odc_id', $odc->id)
                ->map(fn (Odc $child) => $this->odcNode($child, $odcs, $odps, $clients, $pathOdcIds, $pathOdpIds))
                ->values()
                ->all(),
        ];
    }

    /**
     * @param  Collection<int, Odp>  $odps
     * @param  Collection<int|string, Collection<int, Client>>  $clients
     * @param  array<int, true>  $pathOdpIds
     * @return array<string, mixed>
     */
    private function odpNode(Odp $odp, Collection $odps, Collection $clients, array $pathOdpIds): array
    {
        return [
            'id' => $odp->id,
            'code' => $odp->code,
            'name' => $odp->name,
            'output_db' => $odp->output_db,
            'on_path' => isset($pathOdpIds[$odp->id]),
            'clients' => ($clients->get($odp->id) ?? collect())
                ->map(fn (Client $client) => ['id' => $client->id, 'name' => $client->name, 'status' => $client->status])
                ->values()
                ->all(),
            'children' => $odps->where('parent_odp_id', $odp->id)
                ->map(fn (Odp $child) => $this->odpNode($child, $odps, $clients, $pathOdpIds))
                ->values()
                ->all(),
        ];
    }
}
