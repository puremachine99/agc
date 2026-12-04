<?php

namespace App\Services;

use App\Models\BandwidthSource;
use App\Models\Client;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\Material;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

/**
 * What each client cost to put online and how many months of subscription
 * it takes to earn that back.
 *
 * Capital = the standard materials every client uses (one modem, one
 * adaptor...) plus any per-client expense booked against that client.
 * Monthly profit = the package price minus the client's share of the
 * running costs (the average of bandwidth + tax over the last three full
 * months that have data, split across the installed clients).
 */
class ClientInvestmentService
{
    private const OVERHEAD_MONTHS = 3;

    /**
     * Package for "titip" clients: someone else's capital, we only lend the
     * network. They are left out of the capital, overhead and payback maths.
     */
    public const DEPOSIT_PACKAGE_NAME = 'TITIP';

    /** Expense categories that make up the compulsory monthly cost (paid every 25th). */
    public const OVERHEAD_CATEGORIES = ['bandwidth', 'pajak'];

    private const TAX_CATEGORIES = ['pajak'];

    /**
     * @return array{
     *     clients: list<array<string, mixed>>,
     *     packages: list<array<string, mixed>>,
     *     materials: list<array<string, mixed>>,
     *     cost_basis: array<string, mixed>,
     *     summary: array<string, mixed>
     * }
     */
    public function report(?CarbonInterface $now = null): array
    {
        $now ??= Carbon::now();

        $overrideColumn = Schema::hasColumn('clients', 'bandwidth_source_id') ? ['bandwidth_source_id'] : [];

        $clients = Client::query()
            ->with('package:id,name,price')
            // Active only: Data Client hides suspended ones by default, so they must not resurface here.
            ->where('status', Client::STATUS_ACTIVE)
            ->where(fn ($query) => $query
                ->whereNull('package_id')
                ->orWhereDoesntHave('package', fn ($package) => $package
                    ->whereRaw('upper(trim(name)) = ?', [self::DEPOSIT_PACKAGE_NAME])))
            ->orderBy('name')
            ->get(['id', 'name', 'package_id', 'status', 'joined_at', 'router_ip', ...$overrideColumn]);

        $sources = $this->bandwidthSources();

        $materials = Material::query()->where('is_active', true)->orderBy('name')->get();
        $kitCost = round($materials->sum(fn (Material $material): float => $material->costPerClient()), 2);

        $extras = Expense::query()
            ->whereIn('client_id', $clients->pluck('id'))
            ->whereIn('category', ExpenseCategory::perClientKeys())
            ->selectRaw('client_id, sum(amount) as total')
            ->groupBy('client_id')
            ->pluck('total', 'client_id');

        [$overheadByClient, $sourceByClient, $bandwidthByClient, $costBasis] = $this->overheadPerClient($clients, $sources, $now);

        $rows = $clients->map(function (Client $client) use ($kitCost, $extras, $overheadByClient, $sourceByClient, $bandwidthByClient, $now): array {
            $overhead = $overheadByClient[$client->id];
            $investment = round($kitCost + (float) ($extras[$client->id] ?? 0), 2);
            $price = (float) ($client->package?->price ?? 0);
            $profit = round($price - $overhead, 2);
            $paybackMonths = $profit > 0 ? round($investment / $profit, 1) : null;
            $monthsActive = $client->joined_at
                ? (int) floor(abs($client->joined_at->diffInMonths($now)))
                : 0;
            // Estimated position: profit earned over the months running, minus the capital.
            $balance = round($monthsActive * $profit - $investment, 2);

            return [
                'id' => $client->id,
                'name' => $client->name,
                'package' => $client->package?->name,
                'status' => $client->status,
                'bandwidth_source' => $sourceByClient[$client->id],
                'bandwidth_source_id' => $client->getAttribute('bandwidth_source_id'),
                'overhead' => $overhead,
                'bandwidth_cost' => $bandwidthByClient[$client->id],
                'investment' => $investment,
                'monthly_price' => $price,
                'monthly_profit' => $profit,
                'payback_months' => $paybackMonths,
                'months_active' => $monthsActive,
                'balance' => $balance,
                'recovered' => $profit > 0 && $balance >= 0,
                'months_left' => $paybackMonths !== null ? max(0, round($paybackMonths - $monthsActive, 1)) : null,
            ];
        })->values();

        $packages = $rows->groupBy(fn (array $row): string => $row['package'] ?? 'Tanpa paket')
            ->map(function ($group, string $name) use ($sources): array {
                $first = $group->first();
                $investment = round($group->avg('investment'), 2);
                $profit = round($group->avg('monthly_profit'), 2);

                return [
                    'package' => $name,
                    'clients' => $group->count(),
                    // These pay no bandwidth, which lifts the package's average profit.
                    'clients_without_source' => $sources->isEmpty() ? 0 : $group->whereNull('bandwidth_source')->count(),
                    'monthly_price' => $first['monthly_price'],
                    'monthly_profit' => $profit,
                    'investment' => $investment,
                    'payback_months' => $profit > 0 ? round($investment / $profit, 1) : null,
                ];
            })
            ->sortBy('package')
            ->values();

        $paybackValues = $rows->pluck('payback_months')->filter(fn ($months) => $months !== null);

        return [
            'clients' => $rows->all(),
            'packages' => $packages->all(),
            'materials' => $materials->map(fn (Material $material): array => [
                'id' => $material->id,
                'name' => $material->name,
                'quantity_used' => round($material->quantity_per_client * $clients->count(), 2),
                'total_cost' => round($material->costPerClient() * $clients->count(), 2),
            ])->all(),
            'cost_basis' => $costBasis,
            'summary' => [
                'clients' => $clients->count(),
                'kit_cost' => $kitCost,
                'overhead_per_client' => round((float) $rows->avg('overhead'), 2),
                'total_investment' => round($rows->sum('investment'), 2),
                'recovered_clients' => $rows->where('recovered', true)->count(),
                'average_payback_months' => $paybackValues->isEmpty() ? null : round($paybackValues->avg(), 1),
            ],
        ];
    }

    /**
     * @return Collection<int, BandwidthSource>
     */
    private function bandwidthSources(): Collection
    {
        if (! Schema::hasTable('bandwidth_sources')) {
            return new Collection;
        }

        return BandwidthSource::query()->where('is_active', true)->get();
    }

    /**
     * Each client's monthly running cost and the bandwidth source it was
     * matched to. With no sources set up, bandwidth + tax expenses are split
     * evenly; with sources, each client pays its own source's bandwidth
     * (fixed bill shared inside the range, or the per-IP price) and the tax
     * is split evenly. Clients outside every range pay no bandwidth.
     *
     * @param  Collection<int, Client>  $clients
     * @param  Collection<int, BandwidthSource>  $sources
     *                                                     The last element lists the figures the shares were worked out from, so
     *                                                     the page can show them.
     * @return array{0: array<int, float>, 1: array<int, string|null>, 2: array<int, float>, 3: array<string, mixed>}
     */
    private function overheadPerClient(Collection $clients, Collection $sources, CarbonInterface $now): array
    {
        $overhead = [];
        $sourceName = [];
        $bandwidthCost = [];
        $pooled = $sources->isEmpty();
        $shared = $this->monthlyAverage($pooled ? self::OVERHEAD_CATEGORIES : self::TAX_CATEGORIES, $now);
        $basis = [
            'pooled' => $pooled,
            'shared' => [...$shared, 'clients' => $clients->count(), 'share' => 0.0],
            'sources' => [],
        ];

        if ($clients->isEmpty()) {
            return [$overhead, $sourceName, $bandwidthCost, $basis];
        }

        $sharedPerClient = round($shared['average'] / $clients->count(), 2);
        $basis['shared']['share'] = $sharedPerClient;

        if ($pooled) {
            foreach ($clients as $client) {
                $overhead[$client->id] = $sharedPerClient;
                $sourceName[$client->id] = null;
                $bandwidthCost[$client->id] = 0.0;
            }

            return [$overhead, $sourceName, $bandwidthCost, $basis];
        }

        $matched = $clients->groupBy(fn (Client $client): int => $this->sourceFor($client, $sources)?->id ?? 0);

        foreach ($matched as $sourceId => $group) {
            $source = $sources->firstWhere('id', $sourceId);
            $bandwidth = match (true) {
                $source === null => 0.0,
                $source->cost_type === BandwidthSource::TYPE_PER_IP => $source->cost,
                default => round($source->cost / $group->count(), 2),
            };

            if ($source !== null) {
                $basis['sources'][] = [
                    'name' => $source->name,
                    'cost_type' => $source->cost_type,
                    'cost' => $source->cost,
                    'clients' => $group->count(),
                ];
            }

            foreach ($group as $client) {
                $overhead[$client->id] = round($bandwidth + $sharedPerClient, 2);
                $sourceName[$client->id] = $source?->name;
                $bandwidthCost[$client->id] = $bandwidth;
            }
        }

        return [$overhead, $sourceName, $bandwidthCost, $basis];
    }

    /**
     * The source picked by hand on the client wins; otherwise the most
     * specific IP prefix its router IP falls in.
     *
     * @param  Collection<int, BandwidthSource>  $sources
     */
    private function sourceFor(Client $client, Collection $sources): ?BandwidthSource
    {
        $chosen = $client->getAttribute('bandwidth_source_id');

        if ($chosen !== null && $sources->contains('id', $chosen)) {
            return $sources->firstWhere('id', $chosen);
        }

        return $sources
            ->filter(fn (BandwidthSource $source): bool => $source->matches($client->router_ip))
            ->sortByDesc(fn (BandwidthSource $source): int => strlen(rtrim($source->ip_prefix, '.')))
            ->first();
    }

    /**
     * Average monthly total of the given expense categories over the last
     * full months that have any of it booked, so months nobody entered yet
     * do not dilute the cost.
     *
     * @param  list<string>  $categories
     * @return array{average: float, total: float, months: list<string>}
     */
    private function monthlyAverage(array $categories, CarbonInterface $now): array
    {
        $end = $now->copy()->startOfMonth();
        $start = $end->copy()->subMonthsNoOverflow(self::OVERHEAD_MONTHS);

        $expenses = Expense::query()
            ->whereIn('category', $categories)
            ->where('spent_at', '>=', $start->toDateString())
            ->where('spent_at', '<', $end->toDateString())
            ->get(['spent_at', 'amount']);

        $months = $expenses->map(fn (Expense $expense): string => $expense->spent_at->format('Y-m'))->unique()->sort()->values()->all();
        $total = round((float) $expenses->sum('amount'), 2);

        return [
            'average' => $months === [] ? 0.0 : round($total / count($months), 2),
            'total' => $total,
            'months' => $months,
        ];
    }
}
