<?php

namespace App\Services;

use App\Models\CashDeposit;
use App\Models\Client;
use App\Models\Odc;
use App\Models\Odp;
use App\Models\OdpPort;
use App\Models\Olt;
use App\Models\PaymentCancellationRequest;
use App\Models\Sales;
use App\Models\Teknisi;
use App\Models\User;
use App\Models\WorkOrder;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * The extra blocks of the home dashboard, beyond the per-role summaries in
 * DashboardController: money position, people, the teknisi schedule, the
 * queues waiting on someone, and the network. Each is shown only to a user
 * allowed to see it (see DashboardController).
 */
class DashboardOverviewService
{
    /** ODPs this full (used ports / capacity) are listed as nearly full. */
    private const ODP_NEARLY_FULL_RATIO = 0.8;

    private const LIST_LIMIT = 5;

    public function __construct(private readonly FinanceSummaryService $finance) {}

    /**
     * This month's cash flow next to last month's, what the business is
     * owed / owes right now, and twelve months of income against costs.
     *
     * @return array<string, mixed>
     */
    public function finance(): array
    {
        $now = Carbon::now();
        $lastMonth = $now->copy()->startOfMonth()->subMonthNoOverflow();

        $trend = collect([
            ...$this->finance->monthly($now->year - 1),
            ...$this->finance->monthly($now->year),
        ])
            ->map(fn (array $row, int $index): array => [...$row, 'year' => $index < 12 ? $now->year - 1 : $now->year])
            ->slice($now->month, 12)
            ->map(fn (array $row): array => [
                'label' => $row['label'].($row['month'] === 1 ? " '".substr((string) $row['year'], 2) : ''),
                'received' => $row['received'],
                'cost' => $row['cost'],
                'net' => $row['net'],
            ])
            ->values()
            ->all();

        $deposits = $this->finance->collectorDeposits($now->copy()->startOfMonth(), $now->copy()->endOfMonth());

        return [
            'this_month' => $this->finance->totals($now->copy()->startOfMonth(), $now->copy()->endOfMonth()),
            'last_month' => $this->finance->totals($lastMonth, $lastMonth->copy()->endOfMonth()),
            'position' => $this->finance->position(),
            'trend' => $trend,
            'held_by_collectors' => collect($deposits['collectors'])
                ->filter(fn (array $row): bool => $row['available'] + $row['pending'] > 0)
                ->take(self::LIST_LIMIT)
                ->map(fn (array $row): array => [
                    'name' => $row['name'],
                    'amount' => $row['available'] + $row['pending'],
                    'pending' => $row['pending'],
                    'oldest_paid_at' => $row['oldest_paid_at'],
                ])
                ->values()
                ->all(),
        ];
    }

    /**
     * Clients by status and how the base grew, plus the team behind it.
     *
     * @return array<string, mixed>
     */
    public function people(): array
    {
        $now = Carbon::now();

        $byStatus = Client::query()
            ->toBase()
            ->groupBy('status')
            ->selectRaw('status, count(*) as total')
            ->pluck('total', 'status');

        $joinedFrom = $now->copy()->startOfMonth()->subMonthsNoOverflow(11);
        $joined = Client::query()
            ->where('joined_at', '>=', $joinedFrom)
            ->get(['joined_at'])
            ->countBy(fn (Client $client): string => Carbon::parse($client->joined_at)->format('Y-m'));

        $growth = collect(range(11, 0))
            ->map(function (int $monthsAgo) use ($now, $joined): array {
                $month = $now->copy()->startOfMonth()->subMonthsNoOverflow($monthsAgo);

                return [
                    'label' => $month->translatedFormat('M'),
                    'paid' => (float) ($joined[$month->format('Y-m')] ?? 0),
                    'pending' => 0.0,
                ];
            })
            ->values()
            ->all();

        $topSales = Sales::query()
            ->where('status', 'active')
            ->withCount([
                'clients as new_this_month' => fn (Builder $query) => $query
                    ->whereYear('joined_at', $now->year)
                    ->whereMonth('joined_at', $now->month),
                'clients as active_clients' => fn (Builder $query) => $query->where('status', Client::STATUS_ACTIVE),
            ])
            ->orderByDesc('new_this_month')
            ->orderByDesc('active_clients')
            ->limit(self::LIST_LIMIT)
            ->get(['id', 'name'])
            ->map(fn (Sales $sales): array => $sales->only(['id', 'name', 'new_this_month', 'active_clients']))
            ->all();

        $openStatuses = ['pending', 'in_progress', 'awaiting_approval'];
        $teknisiLoad = Teknisi::query()
            ->orderBy('name')
            ->get(['id', 'name', 'type'])
            ->map(fn (Teknisi $teknisi): array => [
                'id' => $teknisi->id,
                'name' => $teknisi->name,
                'open' => WorkOrder::query()->assignedTo($teknisi)->whereIn('status', $openStatuses)->count(),
                'completed_this_month' => WorkOrder::query()->assignedTo($teknisi)
                    ->where('status', 'completed')
                    ->whereYear('completed_at', $now->year)
                    ->whereMonth('completed_at', $now->month)
                    ->count(),
            ])
            ->sortByDesc('open')
            ->values()
            ->all();

        return [
            'clients' => [
                'active' => (int) ($byStatus[Client::STATUS_ACTIVE] ?? 0),
                'pending_installation' => (int) ($byStatus[Client::STATUS_PENDING_INSTALLATION] ?? 0),
                'suspended' => (int) ($byStatus[Client::STATUS_SUSPENDED] ?? 0),
                'inactive' => (int) ($byStatus[Client::STATUS_INACTIVE] ?? 0),
                'trashed' => Client::onlyTrashed()->count(),
                'new_this_month' => (int) ($joined[$now->format('Y-m')] ?? 0),
            ],
            'growth' => $growth,
            'team' => [
                'sales' => Sales::query()->where('status', 'active')->count(),
                'teknisi' => count($teknisiLoad),
                'collectors' => User::query()->collectors()->count(),
                'users' => User::query()->count(),
            ],
            'top_sales' => $topSales,
            'teknisi_load' => $teknisiLoad,
        ];
    }

    /**
     * Work orders scheduled in one month, for the calendar. A teknisi sees
     * only their own; someone who manages every job sees them all.
     *
     * @return array<string, mixed>
     */
    public function schedule(CarbonInterface $month, ?Teknisi $onlyFor): array
    {
        $scoped = fn (): Builder => WorkOrder::query()
            ->when($onlyFor, fn (Builder $query, Teknisi $teknisi) => $query->assignedTo($teknisi))
            ->where('status', '!=', 'cancelled');

        $events = $scoped()
            ->whereBetween('scheduled_at', [$month->copy()->startOfMonth(), $month->copy()->endOfMonth()])
            ->with(['client:id,name,village', 'teknisi:id,name', 'partnerTeknisi:id,name'])
            ->orderBy('scheduled_at')
            ->get(['id', 'client_id', 'teknisi_id', 'partner_teknisi_id', 'type', 'status', 'scheduled_at', 'route_note'])
            ->map(fn (WorkOrder $workOrder): array => [
                'id' => $workOrder->id,
                'type' => $workOrder->type,
                'status' => $workOrder->status,
                'scheduled_at' => $workOrder->scheduled_at?->toIso8601String(),
                'client' => $workOrder->client?->only(['id', 'name', 'village']),
                'teknisi' => collect([$workOrder->teknisi, $workOrder->partnerTeknisi])
                    ->filter()
                    ->map(fn (Teknisi $teknisi): array => $teknisi->only(['id', 'name']))
                    ->values()
                    ->all(),
                'note' => $workOrder->route_note,
            ])
            ->all();

        $unscheduled = $scoped()
            ->whereNull('scheduled_at')
            ->whereIn('status', ['pending', 'in_progress']);

        return [
            'month' => $month->format('Y-m'),
            'events' => $events,
            'unscheduled_count' => (clone $unscheduled)->count(),
            'unscheduled' => (clone $unscheduled)
                ->with(['client:id,name', 'teknisi:id,name'])
                ->oldest()
                ->limit(self::LIST_LIMIT)
                ->get(['id', 'client_id', 'teknisi_id', 'type', 'status', 'created_at'])
                ->map(fn (WorkOrder $workOrder): array => [
                    'id' => $workOrder->id,
                    'type' => $workOrder->type,
                    'status' => $workOrder->status,
                    'client' => $workOrder->client?->only(['id', 'name']),
                    'teknisi' => $workOrder->teknisi?->name,
                ])
                ->all(),
            'teknisi_options' => $onlyFor
                ? []
                : Teknisi::query()->orderBy('name')->get(['id', 'name'])->map->only(['id', 'name'])->all(),
        ];
    }

    /**
     * Things waiting on this user, one entry per queue they can act on.
     *
     * @return list<array{key: string, label: string, count: int, amount: float|null, tone: string}>
     */
    public function attention(User $user): array
    {
        $items = [];

        if ($user->can('work_orders.approve')) {
            $items[] = [
                'key' => 'work_orders_awaiting_approval',
                'label' => 'Work order menunggu ACC',
                'count' => WorkOrder::query()->where('status', 'awaiting_approval')->count(),
                'amount' => null,
                'tone' => 'warning',
            ];
        }

        if ($user->can('collector.receive_deposits')) {
            $pending = CashDeposit::query()->where('status', CashDeposit::PENDING);

            $items[] = [
                'key' => 'deposits_pending',
                'label' => 'Setoran collector menunggu diterima',
                'count' => (clone $pending)->count(),
                'amount' => (float) (clone $pending)->sum('amount'),
                'tone' => 'warning',
            ];
        }

        if ($user->can('payments.delete')) {
            $items[] = [
                'key' => 'cancellations_pending',
                'label' => 'Pengajuan pembatalan pembayaran',
                'count' => PaymentCancellationRequest::query()->where('status', PaymentCancellationRequest::PENDING)->count(),
                'amount' => null,
                'tone' => 'critical',
            ];
        }

        if ($user->can('clients.view')) {
            $items[] = [
                'key' => 'clients_pending_installation',
                'label' => 'Client menunggu pemasangan',
                'count' => Client::query()->where('status', Client::STATUS_PENDING_INSTALLATION)->count(),
                'amount' => null,
                'tone' => 'info',
            ];
        }

        if ($user->can('work_orders.view_all')) {
            $items[] = [
                'key' => 'work_orders_unscheduled',
                'label' => 'Work order belum dijadwalkan',
                'count' => WorkOrder::query()->whereNull('scheduled_at')->whereIn('status', ['pending', 'in_progress'])->count(),
                'amount' => null,
                'tone' => 'info',
            ];
        }

        return $items;
    }

    /**
     * Size of the network, how full the ODPs are, and clients whose signal
     * is outside the healthy range.
     *
     * @return array<string, mixed>
     */
    public function network(): array
    {
        $thresholds = config('pon.power_thresholds');

        $odps = Odp::query()
            ->withCount(['ports as used_ports' => fn (Builder $query) => $query->whereNotNull('client_id')])
            ->get(['id', 'code', 'name', 'capacity_ports', 'status']);

        $capacity = (int) $odps->sum('capacity_ports');
        $used = (int) $odps->sum('used_ports');

        $nearlyFull = $odps
            ->filter(fn (Odp $odp): bool => $odp->capacity_ports > 0 && $odp->used_ports / $odp->capacity_ports >= self::ODP_NEARLY_FULL_RATIO)
            ->sortByDesc(fn (Odp $odp): float => $odp->used_ports / $odp->capacity_ports)
            ->take(self::LIST_LIMIT)
            ->map(fn (Odp $odp): array => [
                'id' => $odp->id,
                'code' => $odp->code,
                'name' => $odp->name,
                'used' => (int) $odp->used_ports,
                'capacity' => (int) $odp->capacity_ports,
            ])
            ->values()
            ->all();

        $measuredPorts = OdpPort::query()->whereNotNull('client_id')->whereNotNull('final_power_db');

        return [
            'olts' => Olt::query()->count(),
            'odcs' => Odc::query()->count(),
            'odps' => $odps->count(),
            'ports_used' => $used,
            'ports_capacity' => $capacity,
            'nearly_full' => $nearlyFull,
            'nearly_full_count' => $odps->filter(fn (Odp $odp): bool => $odp->capacity_ports > 0 && $odp->used_ports / $odp->capacity_ports >= self::ODP_NEARLY_FULL_RATIO)->count(),
            'power' => [
                'good' => (clone $measuredPorts)->whereBetween('final_power_db', [$thresholds['good_min_dbm'], $thresholds['overload_max_dbm']])->count(),
                'warning' => (clone $measuredPorts)->where('final_power_db', '<', $thresholds['good_min_dbm'])->where('final_power_db', '>=', $thresholds['warning_min_dbm'])->count(),
                'bad' => (clone $measuredPorts)->where(fn (Builder $query) => $query
                    ->where('final_power_db', '<', $thresholds['warning_min_dbm'])
                    ->orWhere('final_power_db', '>', $thresholds['overload_max_dbm']))
                    ->count(),
            ],
        ];
    }
}
