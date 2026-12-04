<?php

namespace App\Http\Controllers\Billing;

use App\Http\Controllers\Billing\Concerns\LoadsInvoiceClientDetails;
use App\Http\Controllers\Concerns\ReadsTableQuery;
use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Models\CollectorList;
use App\Models\Invoice;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

class CollectionScheduleController extends Controller
{
    use LoadsInvoiceClientDetails;
    use ReadsTableQuery;

    /** How many days ahead a bill counts as "coming up". */
    public const SOON_DAYS = 3;

    /** Bills per page of the list beside the calendar. */
    public const PER_PAGE = 15;

    /**
     * The day a bill is collected: the day agreed after a failed visit, or
     * else its due date.
     */
    private const COLLECTION_DATE = 'date(coalesce(invoices.collect_on, invoices.due_date))';

    /** What is still owed on a bill after partial payments. */
    private const OWED = 'invoices.amount - (select coalesce(sum(payments.amount), 0) from payments where payments.invoice_id = invoices.id)';

    /**
     * The collection schedule. The calendar and the warning cards only get
     * per-day and per-bucket totals; the bills themselves come one page at a
     * time: those of the day picked on the calendar, or else every unpaid
     * bill that is late, due today or due within {@see self::SOON_DAYS}
     * days. Each bill sits on its collection date (see
     * {@see Invoice::collectionDate()}). Rp0 bills are left out.
     */
    public function index(Request $request): Response
    {
        $user = $request->user();
        $seesAllLists = $user->can('collector.view_all');
        $today = Carbon::today();
        $soonUntil = $today->copy()->addDays(self::SOON_DAYS)->toDateString();

        $monthParam = $request->query('month');
        $month = is_string($monthParam) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $monthParam) === 1
            ? Carbon::createFromFormat('!Y-m', $monthParam)
            : $today->copy()->startOfMonth();

        $dateParam = $request->query('date');
        $date = is_string($dateParam) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateParam) === 1 && strtotime($dateParam) !== false
            ? $dateParam
            : null;

        $collectorParam = $request->query('collector');
        // Only someone seeing every list can narrow to one collector.
        $collectorId = $seesAllLists && is_string($collectorParam) && ctype_digit($collectorParam) ? (int) $collectorParam : null;

        $search = $this->searchTerm($request);

        $scoped = fn (): Builder => Invoice::query()
            ->where('invoices.amount', '>', 0)
            ->when(! $seesAllLists, fn (Builder $query) => $this->onListsOf($query, $user->id))
            ->when($collectorId, fn (Builder $query, int $id) => $this->onListsOf($query, $id));

        return Inertia::render('collector/Schedule', [
            'month' => $month->format('Y-m'),
            'today' => $today->toDateString(),
            'soonDays' => self::SOON_DAYS,
            'filters' => ['date' => $date, 'search' => $search],
            'calendar' => fn (): array => $this->calendar($scoped(), $month),
            'summary' => fn (): array => $this->summary($scoped(), $today->toDateString(), $soonUntil),
            'bills' => fn (): LengthAwarePaginator => $this->bills($scoped(), $date, $search, $soonUntil),
            'seesAllLists' => $seesAllLists,
            'selectedCollector' => $collectorId,
            'collectorOptions' => $seesAllLists
                ? User::query()
                    ->whereIn('id', CollectorList::query()->whereNotNull('collector_id')->select('collector_id'))
                    ->orderBy('name')
                    ->get(['id', 'name'])
                : [],
        ]);
    }

    /**
     * @param  Builder<Invoice>  $query
     */
    private function onListsOf(Builder $query, int $collectorId): void
    {
        $query->whereHas('client.collectorList', fn (Builder $list) => $list->where('collector_id', $collectorId));
    }

    /**
     * Per day of the month: how many bills are still open and how much they
     * owe, and how many are paid.
     *
     * @param  Builder<Invoice>  $query
     * @return list<array{date: string, open_count: int, open_total: float, paid_count: int}>
     */
    private function calendar(Builder $query, Carbon $month): array
    {
        return $query->toBase()
            ->whereRaw(self::COLLECTION_DATE.' between ? and ?', [
                $month->copy()->startOfMonth()->toDateString(),
                $month->copy()->endOfMonth()->toDateString(),
            ])
            ->selectRaw(self::COLLECTION_DATE.' as day')
            ->selectRaw("sum(case when invoices.status <> 'paid' then 1 else 0 end) as open_count")
            ->selectRaw("coalesce(sum(case when invoices.status <> 'paid' then ".self::OWED.' else 0 end), 0) as open_total')
            ->selectRaw("sum(case when invoices.status = 'paid' then 1 else 0 end) as paid_count")
            ->groupByRaw(self::COLLECTION_DATE)
            ->get()
            ->map(fn (object $row): array => [
                'date' => substr((string) $row->day, 0, 10),
                'open_count' => (int) $row->open_count,
                'open_total' => max(0.0, (float) $row->open_total),
                'paid_count' => (int) $row->paid_count,
            ])
            ->values()
            ->all();
    }

    /**
     * The warning cards: unpaid bills late, due today and due soon, with
     * what they still owe.
     *
     * @param  Builder<Invoice>  $query
     * @return array{late: array{count: int, total: float}, today: array{count: int, total: float}, soon: array{count: int, total: float}}
     */
    private function summary(Builder $query, string $today, string $soonUntil): array
    {
        $date = self::COLLECTION_DATE;
        $owed = self::OWED;

        $row = $query->toBase()
            ->where('invoices.status', '<>', 'paid')
            ->whereRaw("{$date} <= ?", [$soonUntil])
            ->selectRaw("sum(case when {$date} < ? then 1 else 0 end) as late_count", [$today])
            ->selectRaw("coalesce(sum(case when {$date} < ? then {$owed} else 0 end), 0) as late_total", [$today])
            ->selectRaw("sum(case when {$date} = ? then 1 else 0 end) as today_count", [$today])
            ->selectRaw("coalesce(sum(case when {$date} = ? then {$owed} else 0 end), 0) as today_total", [$today])
            ->selectRaw("sum(case when {$date} > ? then 1 else 0 end) as soon_count", [$today])
            ->selectRaw("coalesce(sum(case when {$date} > ? then {$owed} else 0 end), 0) as soon_total", [$today])
            ->first();

        $bucket = fn (string $key): array => [
            'count' => (int) ($row->{"{$key}_count"} ?? 0),
            'total' => max(0.0, (float) ($row->{"{$key}_total"} ?? 0)),
        ];

        return ['late' => $bucket('late'), 'today' => $bucket('today'), 'soon' => $bucket('soon')];
    }

    /**
     * One page of bills: the picked day's (open ones first), or the agenda
     * of unpaid bills up to {@see self::SOON_DAYS} days ahead, earliest
     * first. Each comes with what Terima Bayaran and Detail need.
     *
     * @param  Builder<Invoice>  $query
     */
    private function bills(Builder $query, ?string $date, ?string $search, string $soonUntil): LengthAwarePaginator
    {
        if ($date) {
            $query->whereRaw(self::COLLECTION_DATE.' = ?', [$date])
                ->orderByRaw("case when invoices.status = 'paid' then 1 else 0 end");
        } else {
            $query->where('invoices.status', '<>', 'paid')
                ->whereRaw(self::COLLECTION_DATE.' <= ?', [$soonUntil]);
        }

        $query->when($search, function (Builder $query, string $search): void {
            $pattern = $this->likePattern($search);

            $query->whereHas('client', fn (Builder $client) => $client->where(function (Builder $client) use ($search, $pattern): void {
                $client->where('name', 'like', $pattern)
                    ->orWhere('phone', 'like', $pattern)
                    ->orWhere('address', 'like', $pattern)
                    ->orWhere('village', 'like', $pattern);

                if (ctype_digit($search)) {
                    $client->orWhere('id', (int) $search);
                }
            }));
        });

        return $query
            ->orderByRaw(self::COLLECTION_DATE)
            ->orderBy(Client::query()->select('name')->whereColumn('clients.id', 'invoices.client_id'))
            ->orderBy('invoices.id')
            ->with([
                ...$this->clientDetailRelations(),
                'collectionAttempts.collector:id,name',
            ])
            ->withSum('payments as paid_amount', 'amount')
            ->paginate(self::PER_PAGE)
            ->withQueryString()
            ->through(fn (Invoice $invoice): Invoice => $invoice->setAttribute(
                'collection_date',
                $invoice->collectionDate()?->toDateString(),
            ));
    }
}
