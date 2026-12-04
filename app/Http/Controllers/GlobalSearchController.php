<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\LoadsClientDetail;
use App\Models\Client;
use App\Models\Odc;
use App\Models\Odp;
use App\Models\Olt;
use App\Models\Package;
use App\Models\Sales;
use App\Models\Teknisi;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * The data half of the navbar search: clients, staff and network gear
 * matching what was typed. Each kind only appears for users allowed to
 * open its page, and links there already filtered to the match.
 */
class GlobalSearchController extends Controller
{
    use LoadsClientDetail;

    private const PER_KIND = 6;

    private const CLIENT_STATUSES = [
        'pending_installation' => 'Menunggu Pasang',
        'active' => 'Aktif',
        'inactive' => 'Nonaktif',
        'suspended' => 'Suspend',
    ];

    public function index(Request $request): JsonResponse
    {
        $term = mb_substr(trim((string) $request->query('q', '')), 0, 100);

        if (mb_strlen($term) < 2 && ! ctype_digit($term)) {
            return response()->json(['results' => []]);
        }

        $user = $request->user();
        $pattern = '%'.addcslashes($term, '%_\\').'%';

        $results = collect()
            ->concat($this->clients($user, $term, $pattern))
            ->concat($user->can('users.view') ? $this->users($pattern) : [])
            ->concat($user->can('sales.view') ? $this->sales($pattern) : [])
            ->concat($user->can('teknisi.view') ? $this->teknisi($pattern) : [])
            ->concat($user->can('network.view') ? $this->network($pattern) : [])
            ->concat($user->can('packages.view') ? $this->packages($pattern) : []);

        return response()->json(['results' => $results->values()]);
    }

    /**
     * The full client detail for the popup opened from a search result.
     */
    public function client(Client $client): JsonResponse
    {
        return response()->json(['client' => $this->loadClientDetail($client)]);
    }

    /**
     * Matched on name, phone, address, router IP, modem SN, or the exact
     * client ID when a number is typed. Users with every client open a
     * detail popup; a sales sees only their own clients, on their list.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function clients(User $user, string $term, string $pattern): Collection
    {
        $seesAll = $user->can('clients.view');
        $ownSales = ! $seesAll && $user->can('my_clients.view') ? $user->sales : null;

        if (! $seesAll && ! $ownSales) {
            return collect();
        }

        $isId = ctype_digit($term);

        return Client::query()
            ->when($ownSales, fn (Builder $query) => $query->where('sales_id', $ownSales->id))
            ->where(fn (Builder $query) => $query
                ->when($isId, fn (Builder $query) => $query->whereKey((int) $term))
                ->orWhere('name', 'like', $pattern)
                ->orWhere('phone', 'like', $pattern)
                ->orWhere('address', 'like', $pattern)
                ->orWhere('village', 'like', $pattern)
                ->orWhere('router_ip', 'like', $pattern)
                ->orWhere('modem_sn', 'like', $pattern))
            ->with('package:id,name')
            // The exact ID first, then names starting with the term.
            ->orderByRaw('case when id = ? then 0 when name like ? then 1 else 2 end', [$isId ? (int) $term : 0, addcslashes($term, '%_\\').'%'])
            ->orderBy('name')
            ->limit(self::PER_KIND)
            ->get(['id', 'name', 'phone', 'village', 'status', 'package_id', 'router_ip'])
            ->map(fn (Client $client): array => [
                'key' => 'client-'.$client->id,
                'kind' => 'client',
                'id' => $client->id,
                'title' => $client->name,
                'subtitle' => collect([
                    '#'.$client->id,
                    $client->village,
                    $client->package?->name,
                    $client->phone,
                ])->filter()->implode(' · '),
                'badge' => self::CLIENT_STATUSES[$client->status] ?? $client->status,
                'url' => $seesAll ? null : route('sales.clients.index', ['search' => $client->name], false),
            ]);
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function users(string $pattern): Collection
    {
        return User::query()
            ->where(fn (Builder $query) => $query
                ->where('name', 'like', $pattern)
                ->orWhere('email', 'like', $pattern)
                ->orWhere('phone', 'like', $pattern))
            ->orderBy('name')
            ->limit(self::PER_KIND)
            ->get(['id', 'name', 'email', 'roles'])
            ->map(fn (User $user): array => [
                'key' => 'user-'.$user->id,
                'kind' => 'user',
                'id' => $user->id,
                'title' => $user->name,
                'subtitle' => collect([$user->email, implode(', ', (array) $user->roles)])->filter()->implode(' · '),
                'badge' => null,
                'url' => route('users.index', ['search' => $user->name], false),
            ]);
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function sales(string $pattern): Collection
    {
        return Sales::query()
            ->where(fn (Builder $query) => $query->where('name', 'like', $pattern)->orWhere('phone', 'like', $pattern))
            ->with('parentSales:id,name')
            ->withCount('clients')
            ->orderBy('name')
            ->limit(self::PER_KIND)
            ->get(['id', 'name', 'phone', 'parent_sales_id'])
            ->map(fn (Sales $sales): array => [
                'key' => 'sales-'.$sales->id,
                'kind' => 'sales',
                'id' => $sales->id,
                'title' => $sales->name,
                'subtitle' => collect([
                    $sales->clients_count.' client',
                    $sales->parentSales ? 'Tim '.$sales->parentSales->name : null,
                    $sales->phone,
                ])->filter()->implode(' · '),
                'badge' => null,
                'url' => route('sales.index', ['search' => $sales->name], false),
            ]);
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function teknisi(string $pattern): Collection
    {
        return Teknisi::query()
            ->where(fn (Builder $query) => $query->where('name', 'like', $pattern)->orWhere('phone', 'like', $pattern))
            ->orderBy('name')
            ->limit(self::PER_KIND)
            ->get(['id', 'name', 'phone', 'type'])
            ->map(fn (Teknisi $teknisi): array => [
                'key' => 'teknisi-'.$teknisi->id,
                'kind' => 'teknisi',
                'id' => $teknisi->id,
                'title' => $teknisi->name,
                'subtitle' => collect([$teknisi->phone])->filter()->implode(' · '),
                'badge' => null,
                'url' => route('teknisi.index', ['search' => $teknisi->name], false),
            ]);
    }

    /**
     * OLT, ODC and ODP, matched on code, name or address.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function network(string $pattern): Collection
    {
        $matches = fn (Builder $query) => $query
            ->where('code', 'like', $pattern)
            ->orWhere('name', 'like', $pattern)
            ->orWhere('address', 'like', $pattern);

        $node = fn (string $kind, string $route, $model, string $subtitle): array => [
            'key' => $kind.'-'.$model->id,
            'kind' => $kind,
            'id' => $model->id,
            'title' => collect([$model->code, $model->name])->filter()->unique()->implode(' — '),
            'subtitle' => $subtitle,
            'badge' => null,
            'url' => route($route, ['search' => $model->code ?: $model->name], false),
        ];

        $olts = Olt::query()->where($matches)->orderBy('name')->limit(self::PER_KIND)->get(['id', 'code', 'name', 'address'])
            ->map(fn (Olt $olt): array => $node('olt', 'network.olts.index', $olt, collect(['OLT', $olt->address])->filter()->implode(' · ')));

        $odcs = Odc::query()->where($matches)->with('olt:id,code,name')->orderBy('name')->limit(self::PER_KIND)->get(['id', 'olt_id', 'code', 'name', 'address'])
            ->map(fn (Odc $odc): array => $node('odc', 'network.odcs.index', $odc, collect(['ODC', $odc->olt ? 'OLT '.($odc->olt->code ?: $odc->olt->name) : null, $odc->address])->filter()->implode(' · ')));

        $odps = Odp::query()->where($matches)->with('odc:id,code,name')->withCount('clients')->orderBy('name')->limit(self::PER_KIND)->get(['id', 'odc_id', 'code', 'name', 'address', 'capacity_ports'])
            ->map(fn (Odp $odp): array => $node('odp', 'network.odps.index', $odp, collect([
                'ODP',
                $odp->odc ? 'ODC '.($odp->odc->code ?: $odp->odc->name) : null,
                $odp->clients_count.($odp->capacity_ports ? '/'.$odp->capacity_ports : '').' client',
                $odp->address,
            ])->filter()->implode(' · ')));

        return $olts->concat($odcs)->concat($odps);
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function packages(string $pattern): Collection
    {
        return Package::query()
            ->where('name', 'like', $pattern)
            ->orderBy('name')
            ->limit(self::PER_KIND)
            ->get(['id', 'name', 'speed_mbps', 'price', 'is_active'])
            ->map(fn (Package $package): array => [
                'key' => 'package-'.$package->id,
                'kind' => 'package',
                'id' => $package->id,
                'title' => $package->name,
                'subtitle' => collect([
                    $package->speed_mbps ? $package->speed_mbps.' Mbps' : null,
                    'Rp'.number_format((float) $package->price, 0, ',', '.').'/bln',
                ])->filter()->implode(' · '),
                'badge' => $package->is_active ? null : 'Nonaktif',
                'url' => route('packages.index', ['search' => $package->name], false),
            ]);
    }
}
