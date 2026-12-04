<?php

namespace App\Services;

use App\Models\Client;
use App\Models\Commission;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Sales;
use App\Models\SalesCommissionRule;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;

class CommissionService
{
    /**
     * Credit the "first join" commission when a new client is signed up:
     * the closing sales's own rule, plus their kepala's share (see
     * {@see KepalaCommissionShare}) if the closing sales reports to someone.
     */
    public function creditFirstJoin(Client $client, ?Invoice $invoice = null): void
    {
        // Never twice per client, whether the first one came live or from
        // backfilled ("Input Riwayat") payments.
        if (Commission::query()->where('client_id', $client->id)->where('type', 'first_join')->exists()) {
            return;
        }

        $this->credit($client->sales, $client, $invoice, 'first_join');
    }

    /**
     * Credit the "monthly" commission once an invoice is marked paid.
     */
    public function creditMonthly(Invoice $invoice): void
    {
        $this->credit($invoice->client->sales, $invoice->client, $invoice, 'monthly');
    }

    /**
     * Credit the commissions a client's backfilled ("Input Riwayat") payments
     * earned, each dated on its real payment date and flagged `is_history`
     * so payroll can track them apart. Safe to run again: an invoice that
     * already carries a commission is skipped, and the first-join fee is
     * credited at most once per client. Invoices billed at Rp0 earn nothing.
     *
     * The client's first payment is decided by payment date (not invoice id,
     * since history is often entered after newer invoices already exist),
     * unless a live payment already released the first-join commission —
     * then every backfilled month counts as a regular monthly payment.
     *
     * @return int The number of commissions created.
     */
    public function creditHistory(Client $client): int
    {
        $client->loadMissing('sales.parentSales');

        if (! $client->sales) {
            return 0;
        }

        $paidInvoices = Invoice::query()
            ->where('client_id', $client->id)
            ->where('status', 'paid')
            ->whereNotNull('paid_at')
            ->orderBy('paid_at')
            ->orderBy('period_year')
            ->orderBy('period_month')
            ->get();

        $historyInvoiceIds = Payment::query()
            ->where('is_history', true)
            ->whereIn('invoice_id', $paidInvoices->modelKeys())
            ->pluck('invoice_id')
            ->unique();

        $creditedInvoiceIds = Commission::query()
            ->whereIn('invoice_id', $historyInvoiceIds)
            ->pluck('invoice_id')
            ->unique();

        $firstJoinReleasedLive = Commission::query()
            ->where('client_id', $client->id)
            ->where('type', 'first_join')
            ->where('is_history', false)
            ->exists();

        $firstPaidInvoiceId = $firstJoinReleasedLive ? null : $paidInvoices->first()?->id;

        // Looked up once for the whole client, not once per invoice.
        $firstJoinCredited = $firstJoinReleasedLive || Commission::query()
            ->where('client_id', $client->id)
            ->where('type', 'first_join')
            ->exists();
        $earners = $this->earnersFor($client->sales);

        $created = 0;

        foreach ($paidInvoices as $invoice) {
            if (! $historyInvoiceIds->contains($invoice->id)
                || $creditedInvoiceIds->contains($invoice->id)
                || (float) $invoice->amount <= 0) {
                continue;
            }

            $isFirstPayment = $invoice->id === $firstPaidInvoiceId;

            $created += $this->credit($client->sales, $client, $invoice, 'monthly', isFirstInvoice: $isFirstPayment, isHistory: true, earners: $earners);

            if ($isFirstPayment && ! $firstJoinCredited) {
                $created += $this->credit($client->sales, $client, $invoice, 'first_join', isHistory: true, earners: $earners);
                $firstJoinCredited = true;
            }
        }

        return $created;
    }

    /**
     * Preview the total monthly commission of many unpaid invoices at once —
     * the same figure as summing {@see estimateMonthly()} per invoice, but
     * with a fixed number of queries however many invoices there are.
     *
     * @param  EloquentCollection<int, Invoice>  $invoices  Needs `id` and `client_id`.
     */
    public function estimateMonthlyTotal(EloquentCollection $invoices): float
    {
        if ($invoices->isEmpty()) {
            return 0.0;
        }

        $clientSales = Client::query()->whereIn('id', $invoices->pluck('client_id')->unique())->pluck('sales_id', 'id');
        $parentOf = Sales::query()->whereIn('id', $clientSales->filter()->unique())->pluck('parent_sales_id', 'id');

        $rules = SalesCommissionRule::query()
            ->whereIn('sales_id', $parentOf->keys()->merge($parentOf->filter()->values())->unique())
            ->where('type', 'self')
            ->get()
            ->groupBy('sales_id')
            ->map(fn ($group) => $group->keyBy('type'));

        $firstInvoiceIds = $this->firstInvoiceIds($invoices);

        return (float) $invoices->sum(function (Invoice $invoice) use ($clientSales, $parentOf, $rules, $firstInvoiceIds): float {
            $salesId = $clientSales[$invoice->client_id] ?? null;

            if ($salesId === null) {
                return 0.0;
            }

            $isFirst = $firstInvoiceIds->contains($invoice->id);
            // A sales with no commission rule set up yet earns nothing here.
            $total = $rules->get($salesId)?->get('self')?->monthlyAmountFor($isFirst) ?? 0.0;

            $parentId = $parentOf[$salesId] ?? null;

            if ($parentId !== null) {
                $total += (new KepalaCommissionShare(
                    $rules->get($parentId)?->get('self'),
                    $rules->get($salesId)?->get('self'),
                ))->monthlyAmountFor($isFirst);
            }

            return $total;
        });
    }

    /**
     * What one sales would earn if these unpaid invoices were paid, by the
     * Aturan Komisi: their own monthly rate on their own clients' bills,
     * and — as a kepala — their share (own rate minus the referral's) on
     * their referrals' clients' bills; plus the first-join fee on a client's
     * first bill while none has been credited yet. Bills of anyone else's
     * clients, and Rp0 bills, earn them nothing.
     *
     * @param  EloquentCollection<int, Invoice>  $invoices  Unpaid; needs `id`, `client_id` and `amount`.
     */
    public function estimateEarningsFor(Sales $earner, EloquentCollection $invoices): float
    {
        return (float) array_sum($this->estimatePerInvoice($earner, $invoices));
    }

    /**
     * The estimate of {@see estimateEarningsFor()} bill by bill.
     *
     * @param  EloquentCollection<int, Invoice>  $invoices  Unpaid; needs `id`, `client_id` and `amount`.
     * @return array<int, float> Invoice id => what the sales would earn from it.
     */
    public function estimatePerInvoice(Sales $earner, EloquentCollection $invoices): array
    {
        $invoices = $invoices->filter(fn (Invoice $invoice): bool => (float) $invoice->amount > 0)->values();

        if ($invoices->isEmpty()) {
            return [];
        }

        $selfRule = $earner->commissionRules()->where('type', 'self')->first();
        $referralRules = $earner->childSales()
            ->with(['commissionRules' => fn ($query) => $query->where('type', 'self')])
            ->get()
            ->mapWithKeys(fn (Sales $referral) => [$referral->id => new KepalaCommissionShare($selfRule, $referral->commissionRules->first())]);

        $clientIds = $invoices->pluck('client_id')->unique();
        $salesOfClient = Client::query()->whereIn('id', $clientIds)->pluck('sales_id', 'id');
        $firstInvoiceIds = $this->firstInvoiceIds(new EloquentCollection($invoices->all()));
        $clientsWithFirstJoin = Commission::query()
            ->where('type', 'first_join')
            ->whereIn('client_id', $clientIds)
            ->pluck('client_id')
            ->flip();

        $estimates = [];

        foreach ($invoices as $invoice) {
            $salesId = $salesOfClient[$invoice->client_id] ?? null;
            $rule = $salesId === $earner->id ? $selfRule : ($referralRules[$salesId] ?? null);
            $isFirst = $firstInvoiceIds->contains($invoice->id);

            $amount = $rule?->monthlyAmountFor($isFirst) ?? 0.0;

            if ($isFirst && ! $clientsWithFirstJoin->has($invoice->client_id)) {
                $amount += $rule?->firstJoinAmount() ?? 0.0;
            }

            $estimates[$invoice->id] = $amount;
        }

        return $estimates;
    }

    /**
     * What one sales actually earned from these paid invoices, from the
     * commissions on record: the monthly one of each bill, and the first-join
     * fee credited with it (same client, same moment as the payment).
     *
     * @param  EloquentCollection<int, Invoice>  $invoices  Paid; needs `id`, `client_id` and `paid_at`.
     * @return array<int, float> Invoice id => what the sales earned from it.
     */
    public function earnedPerInvoice(Sales $earner, EloquentCollection $invoices): array
    {
        if ($invoices->isEmpty()) {
            return [];
        }

        $monthly = Commission::query()
            ->where('sales_id', $earner->id)
            ->whereIn('invoice_id', $invoices->modelKeys())
            ->groupBy('invoice_id')
            ->selectRaw('invoice_id, sum(amount) as total')
            ->pluck('total', 'invoice_id');

        $firstJoins = Commission::query()
            ->where('sales_id', $earner->id)
            ->where('type', 'first_join')
            ->whereIn('client_id', $invoices->pluck('client_id')->unique())
            ->get(['client_id', 'amount', 'created_at']);

        $earned = [];

        foreach ($invoices as $invoice) {
            $amount = (float) ($monthly[$invoice->id] ?? 0);

            foreach ($firstJoins as $firstJoin) {
                if ($firstJoin->client_id === $invoice->client_id
                    && $invoice->paid_at !== null
                    && $firstJoin->created_at->equalTo($invoice->paid_at)) {
                    $amount += (float) $firstJoin->amount;
                }
            }

            $earned[$invoice->id] = $amount;
        }

        return $earned;
    }

    /**
     * Which of these unpaid invoices would be their client's first payment
     * (see {@see isFirstInvoice()}): the client's oldest bill, and only while
     * the client has nothing paid yet. Found with a fixed number of queries.
     *
     * @param  EloquentCollection<int, Invoice>  $invoices  Unpaid; needs `id` and `client_id`.
     * @return Collection<int, int>
     */
    public function firstInvoiceIds(EloquentCollection $invoices): Collection
    {
        $clientIds = $invoices->pluck('client_id')->unique();

        $firstIdByClient = Invoice::query()
            ->whereIn('client_id', $clientIds)
            ->groupBy('client_id')
            ->selectRaw('client_id, min(id) as first_id')
            ->pluck('first_id', 'client_id');

        $clientsWithPayment = Invoice::query()
            ->whereIn('client_id', $clientIds)
            ->where('status', 'paid')
            ->distinct()
            ->pluck('client_id')
            ->flip();

        return $invoices
            ->filter(fn (Invoice $invoice): bool => ! $clientsWithPayment->has($invoice->client_id)
                && (int) ($firstIdByClient[$invoice->client_id] ?? 0) === $invoice->id)
            ->pluck('id')
            ->values();
    }

    /**
     * Preview the total monthly commission (self + the kepala's share, if
     * the owning sales reports to someone) this invoice would generate once
     * paid — a read-only estimate, nothing is persisted.
     */
    public function estimateMonthly(Invoice $invoice): float
    {
        $sales = $invoice->client->sales;

        if (! $sales) {
            return 0.0;
        }

        $isFirstInvoice = $this->isFirstInvoice($invoice);

        $earned = 0.0;

        foreach ($this->earnersFor($sales) as [, $rule]) {
            $earned += $rule?->monthlyAmountFor($isFirstInvoice) ?? 0.0;
        }

        return $earned;
    }

    /**
     * Whether this invoice is the client's first payment — the one that
     * releases the first-join commission. A paid invoice is the first when
     * no other invoice of the client is paid; an unpaid one (a preview) also
     * needs to be the client's oldest bill.
     *
     * Decided by what is already paid rather than by invoice id alone: a
     * client's "Input Riwayat" months are often entered after a newer live
     * invoice already exists, so they carry higher ids yet were paid first.
     */
    public function isFirstInvoice(Invoice $invoice): bool
    {
        $isPaid = $invoice->status === 'paid';

        return Invoice::query()
            ->where('client_id', $invoice->client_id)
            ->whereKeyNot($invoice->id)
            ->where(fn ($query) => $query
                ->where('status', 'paid')
                ->when(! $isPaid, fn ($query) => $query->orWhere('id', '<', $invoice->id)))
            ->doesntExist();
    }

    /**
     * Who earns from a client of this sales, with the rule that applies: the
     * sales' own "self" rule, then — when they work under a kepala — the
     * kepala's share: the kepala's own "self" rate minus this referral's
     * (see {@see KepalaCommissionShare}).
     *
     * @return list<array{0: Sales, 1: SalesCommissionRule|KepalaCommissionShare|null}>
     */
    private function earnersFor(Sales $sales): array
    {
        $selfRule = $sales->commissionRules()->where('type', 'self')->first();
        $earners = [[$sales, $selfRule]];

        if ($sales->parentSales) {
            $earners[] = [$sales->parentSales, new KepalaCommissionShare(
                $sales->parentSales->commissionRules()->where('type', 'self')->first(),
                $selfRule,
            )];
        }

        return $earners;
    }

    /**
     * @param  'first_join'|'monthly'  $type
     * @param  bool|null  $isFirstInvoice  Overrides the id-based first-invoice check (history backfill).
     * @param  list<array{0: Sales, 1: SalesCommissionRule|KepalaCommissionShare|null}>|null  $earners  Preloaded by a caller crediting many invoices.
     * @return int The number of commissions created.
     */
    private function credit(Sales $sales, Client $client, ?Invoice $invoice, string $type, ?bool $isFirstInvoice = null, bool $isHistory = false, ?array $earners = null): int
    {
        $isFirstInvoice = $type === 'monthly' && $invoice && ($isFirstInvoice ?? $this->isFirstInvoice($invoice));
        $created = 0;

        $amountFor = fn (SalesCommissionRule|KepalaCommissionShare $rule): float => $type === 'first_join'
            ? $rule->firstJoinAmount()
            : $rule->monthlyAmountFor($isFirstInvoice);

        // "monthly" ties to the invoice it was earned from; "first_join"
        // has never recorded an invoice_id, only piggybacks on one to know
        // when to fire — keep that as-is.
        $invoiceId = $type === 'monthly' ? $invoice?->id : null;

        // Stamp the commission with when it was actually earned (the
        // invoice's payment date), not when this line happens to run —
        // otherwise a batch of prepaid/backfilled invoices settled together
        // all pile onto today's date in the reporting trend.
        $earnedAt = $invoice?->paid_at ?? now();

        foreach ($earners ?? $this->earnersFor($sales) as [$earner, $rule]) {
            if (! $rule || $amountFor($rule) <= 0) {
                continue;
            }

            // forceFill: the timestamps aren't mass assignable, and create()
            // would silently drop them in favour of "now".
            (new Commission)->forceFill([
                'sales_id' => $earner->id,
                'client_id' => $client->id,
                'invoice_id' => $invoiceId,
                'type' => $type,
                'amount' => $amountFor($rule),
                'status' => 'pending',
                'is_history' => $isHistory,
                'created_at' => $earnedAt,
                'updated_at' => $earnedAt,
            ])->save();

            $created++;
        }

        return $created;
    }
}
