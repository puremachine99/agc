<?php

namespace App\Services;

use App\Models\Client;
use App\Models\ClientPackageChange;
use App\Models\Commission;
use App\Models\Invoice;
use App\Models\Package;
use App\Models\Payment;
use App\Models\User;
use App\Services\PaymentGateways\PaymentChargeResult;
use App\Services\PaymentGateways\PaymentGateway;
use App\Services\PaymentGateways\PaymentWebhookResult;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class BillingService
{
    public function __construct(
        private readonly PaymentGateway $gateway,
        private readonly CommissionService $commissionService,
        private readonly CashDepositService $cashDeposits,
    ) {}

    /**
     * Generate the invoices of one month, or of every month of a year up to
     * the current month when no month is given (see {@see monthsToBill()}). Each month bills only the clients installed
     * before it (see {@see billingSkipReason()}), and
     * never a second invoice for a month a client already has one for.
     *
     * @return int How many invoices were created.
     */
    public function generateInvoicesFor(int $year, ?int $month = null): int
    {
        $created = 0;

        foreach ($this->monthsToBill($year, $month) as $period) {
            $created += $this->generateMonthlyInvoices($period, $year);
        }

        return $created;
    }

    /**
     * What {@see generateInvoicesFor()} would create, per month and in
     * total, without creating anything.
     *
     * @return array{missing_count: int, missing_total: float, without_package_count: int, free_count: int, too_new_count: int, months: list<array{month: int, missing_count: int, missing_total: float}>}
     */
    public function previewInvoicesFor(int $year, ?int $month = null): array
    {
        $total = ['missing_count' => 0, 'missing_total' => 0.0, 'without_package_count' => 0, 'free_count' => 0, 'too_new_count' => 0, 'months' => []];

        foreach ($this->monthsToBill($year, $month) as $period) {
            $preview = $this->previewMonthlyInvoices($period, $year);

            $total['missing_count'] += $preview['missing_count'];
            $total['missing_total'] += $preview['missing_total'];
            $total['months'][] = ['month' => $period, 'missing_count' => $preview['missing_count'], 'missing_total' => $preview['missing_total']];

            // Skip reasons describe the clients, not the months: report the
            // most a single month skips rather than adding them up.
            foreach (['without_package_count', 'free_count', 'too_new_count'] as $key) {
                $total[$key] = max($total[$key], $preview[$key]);
            }
        }

        return $total;
    }

    /**
     * The months a run covers: the chosen month, or for a whole year every
     * month up to the current one — a later month of this year is only
     * billed when picked on its own.
     *
     * @return list<int>
     */
    public function monthsToBill(int $year, ?int $month = null): array
    {
        if ($month !== null) {
            return [$month];
        }

        $now = Carbon::now();

        return range(1, $year < $now->year ? 12 : min(12, $now->month));
    }

    /**
     * Generate this period's invoice for every active client that should be
     * billed for it and doesn't have one yet (see {@see billingSkipReason()}).
     * Safe to run more than once for the same period: clients already billed
     * are skipped, the DB unique constraint on (client_id, period_month,
     * period_year) backs that up, and a second run started while one is
     * still going is refused instead of racing it.
     */
    public function generateMonthlyInvoices(int $month, int $year): int
    {
        $lock = Cache::lock("billing:generate-invoices:{$year}-{$month}", 300);

        if (! $lock->get()) {
            throw ValidationException::withMessages([
                'period' => 'Tagihan periode ini sedang dibuat. Tunggu sebentar lalu muat ulang halaman.',
            ]);
        }

        try {
            $created = 0;

            foreach ($this->unbilledClients($month, $year) as $client) {
                if ($this->billingSkipReason($client, $month, $year) !== null) {
                    continue;
                }

                if ($this->findOrCreateInvoiceForPeriod($client, $month, $year)->wasRecentlyCreated) {
                    $created++;
                }
            }

            return $created;
        } finally {
            $lock->release();
        }
    }

    /**
     * What {@see generateMonthlyInvoices()} would do for a period, without
     * creating anything: how many active clients would be billed and for how
     * much, and how many still without an invoice it skips and why.
     *
     * @return array{missing_count: int, missing_total: float, without_package_count: int, free_count: int, too_new_count: int}
     */
    public function previewMonthlyInvoices(int $month, int $year): array
    {
        $preview = ['missing_count' => 0, 'missing_total' => 0.0, 'without_package_count' => 0, 'free_count' => 0, 'too_new_count' => 0];

        foreach ($this->unbilledClients($month, $year) as $client) {
            $reason = $this->billingSkipReason($client, $month, $year);

            if ($reason === null) {
                $preview['missing_count']++;
                $preview['missing_total'] += (float) $client->package->price;
            } else {
                $preview[$reason.'_count']++;
            }
        }

        return $preview;
    }

    /**
     * Why a client is not billed for a period, or null when they are: no
     * package (no price), a free (Rp0) package, or the period is not after
     * the month they were installed in (or reactivated in, see
     * `billing_resumed_at`). Billing is postpaid on the day of
     * installation: installed 20 Jan, the first bill is due 20 Feb.
     *
     * @return 'without_package'|'free'|'too_new'|null
     */
    public function billingSkipReason(Client $client, int $month, int $year): ?string
    {
        if (! $client->package) {
            return 'without_package';
        }

        if ((float) $client->package->price <= 0) {
            return 'free';
        }

        // Billing starts the month after installation, or after the client
        // was switched back on, whichever is later: months a client was
        // nonaktif are never back-billed.
        $billingStart = collect([$client->joined_at, $client->billing_resumed_at])->filter()->max();

        if ($billingStart && $year * 12 + $month <= $billingStart->year * 12 + $billingStart->month) {
            return 'too_new';
        }

        return null;
    }

    /**
     * When a client is first billed: the month after installation, due on
     * the day they were installed (the month's last day when it is shorter).
     *
     * @return array{due_day: int, period: string, due_date: string, days_after_join: int}|null Null without a join date.
     */
    public function firstBillingSchedule(Client $client): ?array
    {
        if (! $client->joined_at) {
            return null;
        }

        $joined = $client->joined_at->copy()->startOfDay();
        $period = $joined->copy()->startOfMonth()->addMonthNoOverflow();
        $due = $this->dueDateFor($client, $period->month, $period->year);

        return [
            'due_day' => (int) $client->billing_due_day,
            'period' => $period->format('Y-m'),
            'due_date' => $due->toDateString(),
            'days_after_join' => (int) $joined->diffInDays($due, false),
        ];
    }

    /**
     * A client's due date in a month: their billing day, or the month's last
     * day when it has fewer days (installed the 31st, due 28 Feb).
     */
    public function dueDateFor(Client $client, int $month, int $year): Carbon
    {
        $firstOfMonth = Carbon::create($year, $month, 1);

        return $firstOfMonth->day(min((int) $client->billing_due_day, $firstOfMonth->daysInMonth));
    }

    /**
     * Active clients with no invoice for the period yet, with their package.
     *
     * @return EloquentCollection<int, Client>
     */
    private function unbilledClients(int $month, int $year): EloquentCollection
    {
        return Client::query()
            ->where('status', 'active')
            ->whereDoesntHave('invoices', fn (Builder $invoice) => $invoice
                ->where('period_month', $month)
                ->where('period_year', $year))
            ->with('package:id,price')
            ->get();
    }

    /**
     * Find this client's invoice for the given period, or create it at
     * their current package price — the same logic the monthly generator
     * uses, reused here so a collector can prepay future periods on the
     * spot without waiting for the scheduled run (which will simply find
     * these rows already created and leave them alone).
     */
    private function findOrCreateInvoiceForPeriod(Client $client, int $month, int $year): Invoice
    {
        $client->loadMissing('package:id,price');

        $existing = Invoice::query()
            ->where('client_id', $client->id)
            ->where('period_month', $month)
            ->where('period_year', $year)
            ->first();

        if ($existing) {
            return $existing;
        }

        if (! $client->package) {
            throw ValidationException::withMessages([
                'items' => "Client {$client->name} belum punya paket, jadi tagihan bulan berikutnya belum bisa dibuat. Atur paketnya dulu di Data Client.",
            ]);
        }

        // Same rule as the monthly generator: a free package is never billed,
        // so no Rp0 bill ends up in the collectors' to-do list.
        if ((float) $client->package->price <= 0) {
            throw ValidationException::withMessages([
                'items' => "Client {$client->name} memakai paket gratis, jadi tidak ditagih.",
            ]);
        }

        return Invoice::createOrFirst(
            [
                'client_id' => $client->id,
                'period_month' => $month,
                'period_year' => $year,
            ],
            [
                'amount' => $client->package->price,
                'status' => 'unpaid',
                'due_date' => $this->dueDateFor($client, $month, $year),
            ],
        );
    }

    /**
     * Change a client's package (upgrade/downgrade), recording an audit
     * entry and picking the correct effective period automatically: if this
     * month's invoice was already generated under the old package, the new
     * price only takes effect from next month — that invoice, and every
     * invoice before it, is never touched or recalculated.
     */
    public function changePackage(Client $client, Package $newPackage, ?User $actor = null, ?string $note = null): ClientPackageChange
    {
        $client->loadMissing('package:id,price');

        return DB::transaction(function () use ($client, $newPackage, $actor, $note) {
            $now = Carbon::now();
            $month = $now->month;
            $year = $now->year;

            $currentPeriodAlreadyBilled = Invoice::where('client_id', $client->id)
                ->where('period_month', $month)
                ->where('period_year', $year)
                ->exists();

            if ($currentPeriodAlreadyBilled) {
                $next = $now->copy()->addMonthNoOverflow();
                $month = $next->month;
                $year = $next->year;
            }

            $change = ClientPackageChange::create([
                'client_id' => $client->id,
                'old_package_id' => $client->package_id,
                'old_price' => $client->package?->price,
                'new_package_id' => $newPackage->id,
                'new_price' => $newPackage->price,
                'effective_month' => $month,
                'effective_year' => $year,
                'changed_by' => $actor?->id,
                'note' => $note,
            ]);

            $client->update(['package_id' => $newPackage->id]);

            return $change;
        });
    }

    /**
     * Delete an invoice, paid or not, together with its payments and the
     * still-unpaid commissions it earned. Refused while it waits on a live
     * online payment link (the client could still pay it), when a payment
     * can't be removed (online, or cash already handed in to the office), or
     * when a commission it earned was already paid out to the sales.
     */
    public function deleteInvoice(Invoice $invoice): void
    {
        DB::transaction(function () use ($invoice) {
            $invoice = Invoice::lockForUpdate()->findOrFail($invoice->id);

            if ($invoice->status === 'pending') {
                throw ValidationException::withMessages([
                    'invoice' => 'Invoice ini sedang menunggu pembayaran online (Midtrans), tidak bisa dihapus.',
                ]);
            }

            $payments = $invoice->payments()->lockForUpdate()->get();

            foreach ($payments as $payment) {
                $this->assertPaymentIsManageable($payment, 'invoice');
            }

            $commissions = Commission::where('invoice_id', $invoice->id)->get();

            if ($commissions->contains('status', 'paid')) {
                throw ValidationException::withMessages([
                    'invoice' => 'Komisi sales dari invoice ini sudah dibayar, tidak bisa dihapus.',
                ]);
            }

            $hadHistory = $payments->contains('is_history', true);
            $client = $invoice->client;

            Commission::whereKey($commissions->modelKeys())->delete();
            $invoice->payments()->delete();
            $invoice->delete();

            // Which month was the client's first payment may have moved.
            if ($hadHistory) {
                $this->recreditHistory($client);
            }
        });
    }

    /**
     * Correct an invoice's amount or due date.
     *
     * - Waiting on a live online payment link: refused.
     * - Unpaid with part already paid: the new amount must stay above what
     *   was paid, so there's still a balance to collect.
     * - Paid: the due date can always change. The amount only when it was
     *   settled by a single cash/transfer payment that is still editable;
     *   that payment is corrected with it so the invoice stays exactly paid
     *   (raising it to reopen the invoice would credit commissions twice).
     *
     * @param  array{amount: float|int|string, due_date: string}  $data
     */
    public function updateInvoice(Invoice $invoice, array $data): Invoice
    {
        return DB::transaction(function () use ($invoice, $data): Invoice {
            $invoice = Invoice::lockForUpdate()->findOrFail($invoice->id);
            $newAmount = round((float) $data['amount'], 2);

            if ($invoice->status === 'pending') {
                throw ValidationException::withMessages([
                    'amount' => 'Invoice ini sedang menunggu pembayaran online (Midtrans), tidak bisa diubah.',
                ]);
            }

            $payments = $invoice->payments()->lockForUpdate()->get();
            $paid = (float) $payments->sum('amount');

            if ($invoice->status === 'paid' && $newAmount !== round((float) $invoice->amount, 2)) {
                if ($payments->count() !== 1) {
                    throw ValidationException::withMessages([
                        'amount' => 'Jumlah invoice lunas hanya bisa diubah kalau dibayar dengan satu pembayaran. Invoice ini punya '.$payments->count().' pembayaran; ubah lewat menu Pembayaran.',
                    ]);
                }

                if ($newAmount <= 0) {
                    throw ValidationException::withMessages([
                        'amount' => 'Invoice lunas tidak bisa dijadikan Rp0. Hapus invoicenya saja.',
                    ]);
                }

                $this->assertPaymentIsManageable($payments->first(), 'amount');
                $payments->first()->update(['amount' => $newAmount]);
            } elseif ($invoice->status !== 'paid' && $paid > 0 && $newAmount <= $paid) {
                throw ValidationException::withMessages([
                    'amount' => 'Jumlah harus lebih dari yang sudah dibayar (Rp'.number_format($paid, 0, ',', '.').').',
                ]);
            }

            $invoice->update([
                'amount' => $newAmount,
                'due_date' => $data['due_date'],
            ]);

            return $invoice;
        });
    }

    /**
     * Start a gateway payment (e.g. Midtrans Snap) for an invoice.
     */
    public function payViaGateway(Invoice $invoice): PaymentChargeResult
    {
        return $this->gateway->charge($invoice);
    }

    /**
     * Apply the outcome of a gateway webhook to the matching invoice.
     */
    public function confirmGatewayPayment(PaymentWebhookResult $result): void
    {
        DB::transaction(function () use ($result) {
            $invoice = $this->invoiceForGatewayOrder($result->orderId);
            $isCurrentOrder = $invoice->gateway_order_id === $result->orderId;

            // Midtrans re-sends notifications; once paid, any repeat is a no-op
            // instead of recording the same payment again.
            if ($invoice->status === 'paid') {
                return;
            }

            // An older payment link (VA number / QR) that expired or failed
            // must not override the state of the link the client uses now.
            if (! $isCurrentOrder && $result->status !== 'paid') {
                return;
            }

            if ($result->status === 'paid') {
                Payment::create([
                    'invoice_id' => $invoice->id,
                    'method' => 'midtrans',
                    'amount' => $invoice->amount,
                    'paid_at' => $result->paidAt ?? Carbon::now(),
                ]);

                $this->settleIfCovered($invoice);

                return;
            }

            $invoice->update(['status' => $result->status]);
        });
    }

    /**
     * The invoice a gateway order belongs to. Each "Bayar" click makes a new
     * order (`INV-{invoiceId}-{timestamp}`) and only the latest is stored on
     * the invoice, so a client paying an older VA number / QR is matched by
     * the invoice id inside the order id. The webhook signature was already
     * verified, so the order id can be trusted.
     */
    private function invoiceForGatewayOrder(string $orderId): Invoice
    {
        $invoice = Invoice::where('gateway_order_id', $orderId)->lockForUpdate()->first();

        if ($invoice) {
            return $invoice;
        }

        if (preg_match('/^INV-(\d+)-\d+$/', $orderId, $match)) {
            return Invoice::whereKey((int) $match[1])->lockForUpdate()->firstOrFail();
        }

        throw (new ModelNotFoundException)->setModel(Invoice::class, [$orderId]);
    }

    /**
     * Record a payment a collector took: cash in person, or a transfer the
     * client made to the collector's own account. Either way the money is
     * with the collector until they deposit it (setoran).
     *
     * @param  'cash'|'transfer'  $method
     * @param  array{held_by?: string, payment_account_id?: ?int, transfer_bank?: ?string, transfer_account_number?: ?string, transfer_account_name?: ?string, transfer_proof_path?: ?string}  $transfer  Only for a transfer: whose account got the money, plus its proof.
     */
    public function payCash(Invoice $invoice, User $collector, float $amount, ?string $reference = null, string $method = 'cash', array $transfer = []): Payment
    {
        return DB::transaction(function () use ($invoice, $collector, $amount, $reference, $method, $transfer) {
            // Lock the invoice so a double tap / retried request over a slow
            // connection is processed one at a time and the second one sees
            // the first one's payment instead of recording the cash twice.
            $invoice = Invoice::lockForUpdate()->findOrFail($invoice->id);
            $remaining = round((float) $invoice->amount - (float) $invoice->payments()->sum('amount'), 2);

            if ($invoice->status === 'paid' || $remaining <= 0) {
                throw ValidationException::withMessages([
                    'items' => "Tagihan periode {$invoice->period_month}/{$invoice->period_year} sudah lunas.",
                ]);
            }

            if (round($amount, 2) > $remaining) {
                throw ValidationException::withMessages([
                    'items' => "Pembayaran periode {$invoice->period_month}/{$invoice->period_year} melebihi sisa tagihan (Rp".number_format($remaining, 0, ',', '.').').',
                ]);
            }

            $payment = Payment::create([
                'invoice_id' => $invoice->id,
                'collector_id' => $collector->id,
                'method' => $method,
                'amount' => $amount,
                'reference' => $reference,
                'paid_at' => Carbon::now(),
                ...$this->transferDestination($method, $transfer),
            ]);

            $this->settleIfCovered($invoice);

            return $payment;
        });
    }

    /**
     * Where a collector's payment money sits. Cash is always in the
     * collector's hands; a transfer is with the collector or already in an
     * admin account, and keeps which account and its proof.
     *
     * @param  array<string, mixed>  $transfer
     * @return array<string, mixed>
     */
    private function transferDestination(string $method, array $transfer): array
    {
        if ($method !== 'transfer') {
            return ['held_by' => Payment::HELD_BY_COLLECTOR];
        }

        return [
            'held_by' => ($transfer['held_by'] ?? null) === Payment::HELD_BY_ADMIN ? Payment::HELD_BY_ADMIN : Payment::HELD_BY_COLLECTOR,
            'payment_account_id' => $transfer['payment_account_id'] ?? null,
            'transfer_bank' => $transfer['transfer_bank'] ?? null,
            'transfer_account_number' => $transfer['transfer_account_number'] ?? null,
            'transfer_account_name' => $transfer['transfer_account_name'] ?? null,
            'transfer_proof_path' => $transfer['transfer_proof_path'] ?? null,
        ];
    }

    /**
     * Mark an invoice paid from the Invoice page: a payment for whatever is
     * still owed is recorded on the given date and method, and the invoice
     * settles exactly like a collector's payment (commissions included).
     * Cash is recorded as received by whoever marks it, so it shows in their
     * cash to hand in until it's deposited; a transfer has no collector.
     *
     * @param  'cash'|'transfer'  $method
     */
    public function markPaid(Invoice $invoice, string $method, User $actor, Carbon $paidAt, ?string $reference = null): Payment
    {
        return DB::transaction(function () use ($invoice, $method, $actor, $paidAt, $reference) {
            $invoice = Invoice::lockForUpdate()->findOrFail($invoice->id);

            if ($invoice->status === 'pending') {
                throw ValidationException::withMessages([
                    'invoice' => 'Sedang menunggu pembayaran online (Midtrans).',
                ]);
            }

            $remaining = round((float) $invoice->amount - (float) $invoice->payments()->sum('amount'), 2);

            if ((float) $invoice->amount <= 0) {
                throw ValidationException::withMessages([
                    'invoice' => 'Tagihan Rp0 tidak perlu dilunasi.',
                ]);
            }

            if ($invoice->status === 'paid' || $remaining <= 0) {
                throw ValidationException::withMessages([
                    'invoice' => 'Sudah lunas.',
                ]);
            }

            $payment = Payment::create([
                'invoice_id' => $invoice->id,
                'collector_id' => $method === 'cash' ? $actor->id : null,
                'method' => $method,
                'amount' => $remaining,
                'reference' => $reference,
                'paid_at' => $paidAt,
            ]);

            $this->settleIfCovered($invoice, $paidAt);

            return $payment;
        });
    }

    /**
     * Record several cash payments in one go for a client: existing unpaid
     * invoices (arrears) plus, optionally, future periods that don't have an
     * invoice yet — created on the spot at the client's current package
     * price so the client can pay several months ahead in a single visit.
     *
     * @param  array<int, array{invoice_id?: int, period_month?: int, period_year?: int, amount: float}>  $items
     * @param  'cash'|'transfer'  $method
     * @param  array<string, mixed>  $transfer  See {@see payCash()}.
     * @return array<int, Payment>
     */
    public function payCashBatch(Client $client, array $items, User $collector, ?string $reference = null, string $method = 'cash', array $transfer = []): array
    {
        return DB::transaction(function () use ($client, $items, $collector, $reference, $method, $transfer) {
            $payments = [];

            foreach ($items as $item) {
                if (isset($item['invoice_id'])) {
                    $invoice = Invoice::where('client_id', $client->id)->findOrFail($item['invoice_id']);
                } else {
                    $month = $item['period_month'] ?? throw new \InvalidArgumentException('period_month is required when invoice_id is not given.');
                    $year = $item['period_year'] ?? throw new \InvalidArgumentException('period_year is required when invoice_id is not given.');
                    $invoice = $this->findOrCreateInvoiceForPeriod($client, $month, $year);
                }

                $payments[] = $this->payCash($invoice, $collector, (float) $item['amount'], $reference, $method, $transfer);
            }

            return $payments;
        });
    }

    /**
     * Record a client's payments entered by an admin (admin entry). Each row
     * is one payment that settles one month's invoice in full — created at
     * the current package price if it doesn't exist yet:
     *
     * - a past month: the row's period is the month of its paid date;
     * - a month paid in advance ("bayar di muka", e.g. a whole year at
     *   once): the row names a later `period` and the date it was paid.
     *   Its invoice is issued now and settled straight away, so the
     *   monthly generator finds it already paid and leaves it alone.
     *
     * The commissions those months earned are credited as `is_history`,
     * dated on each payment date, so payroll can either pay them or mark
     * them as already paid outside the app. The payments are flagged
     * `is_history`, so nothing lands in a collector's cash deposit.
     *
     * @param  array<int, array{paid_at: string, period?: string|null}>  $rows  `period` as "YYYY-MM".
     * @return array<int, Payment>
     */
    public function recordHistory(Client $client, array $rows, string $method, ?string $reference = null, ?int $collectorId = null): array
    {
        return DB::transaction(function () use ($client, $rows, $method, $reference, $collectorId) {
            $payments = [];
            $seenPeriods = [];

            foreach ($rows as $row) {
                $paidAt = Carbon::parse($row['paid_at']);
                $period = filled($row['period'] ?? null)
                    ? Carbon::createFromFormat('!Y-m', $row['period'])
                    : $paidAt->copy();
                $periodLabel = $period->format('m/Y');

                if (isset($seenPeriods[$periodLabel])) {
                    throw ValidationException::withMessages([
                        'rows' => "Periode {$periodLabel} diinput lebih dari sekali.",
                    ]);
                }

                $seenPeriods[$periodLabel] = true;

                $invoice = $this->findOrCreateInvoiceForPeriod($client, $period->month, $period->year);
                $invoice = Invoice::lockForUpdate()->findOrFail($invoice->id);
                $remaining = round((float) $invoice->amount - (float) $invoice->payments()->sum('amount'), 2);

                if ($invoice->status === 'paid' || $remaining <= 0) {
                    throw ValidationException::withMessages([
                        'rows' => "Periode {$periodLabel} sudah lunas.",
                    ]);
                }

                $payments[] = Payment::create([
                    'invoice_id' => $invoice->id,
                    'collector_id' => $collectorId,
                    'method' => $method,
                    'amount' => $remaining,
                    'reference' => $reference,
                    'is_history' => true,
                    'paid_at' => $paidAt,
                ]);

                $invoice->update(['status' => 'paid', 'paid_at' => $paidAt]);
            }

            $this->commissionService->creditHistory($client);

            return $payments;
        });
    }

    /**
     * Admin correction of a cash/transfer payment: method, collector, date,
     * note and amount — also once it was handed in (setoran). Everything the
     * payment fed is brought back in line: the invoice is settled or
     * reopened (crediting or revoking its commissions), and the setoran it
     * belongs to is re-totalled. Refused when that would take back a
     * commission already paid out.
     *
     * @param  array{method: string, collector_id: int|null, reference: string|null, paid_at: string, amount?: float|int|string|null}  $data
     */
    public function updatePayment(Payment $payment, array $data, ?User $editor = null): Payment
    {
        return DB::transaction(function () use ($payment, $data, $editor) {
            $payment = Payment::lockForUpdate()->findOrFail($payment->id);
            $this->assertPaymentIsCorrectable($payment);

            $invoice = Invoice::lockForUpdate()->findOrFail($payment->invoice_id);
            $before = $payment->only(['method', 'held_by', 'collector_id', 'reference', 'paid_at', 'amount']);
            $collectorId = $data['collector_id'] !== null ? (int) $data['collector_id'] : null;

            if ($payment->cash_deposit_id !== null && $collectorId !== $payment->collector_id) {
                throw ValidationException::withMessages([
                    'collector_id' => 'Pembayaran ini sudah masuk setoran kolektornya, kolektor tidak bisa diganti. Hapus lalu catat ulang bila perlu.',
                ]);
            }

            $heldBy = $data['method'] === 'cash'
                ? Payment::HELD_BY_COLLECTOR
                : ($data['held_by'] ?? $payment->held_by);

            if ($heldBy !== $payment->held_by && ($payment->cash_deposit_id !== null || $payment->deposited_at !== null)) {
                throw ValidationException::withMessages([
                    'held_by' => 'Pembayaran ini sudah masuk setoran, rekening tujuannya tidak bisa diubah.',
                ]);
            }

            $amount = isset($data['amount']) ? round((float) $data['amount'], 2) : $payment->amount;
            $amountChanged = abs($amount - $payment->amount) > 0.009;
            $otherPayments = (float) $invoice->payments()->whereKeyNot($payment->id)->sum('amount');

            if ($amountChanged) {
                $this->assertAmountIsCorrectable($payment, $invoice, $amount, $otherPayments);
            }

            $payment->update([
                'method' => $data['method'],
                'held_by' => $heldBy,
                'collector_id' => $collectorId,
                'reference' => $data['reference'],
                'paid_at' => Carbon::parse($data['paid_at']),
                'amount' => $amount,
            ]);

            if ($amountChanged) {
                $isCovered = round($otherPayments + $amount, 2) >= round((float) $invoice->amount, 2);

                if ($invoice->status === 'paid' && ! $isCovered) {
                    $invoice->update(['status' => 'unpaid', 'paid_at' => null]);
                    $this->revokeSettlementCommissions($invoice, 'amount');
                } elseif (in_array($invoice->status, ['unpaid', 'failed'], true) && $isCovered) {
                    $this->settleIfCovered($invoice, Carbon::parse($invoice->payments()->max('paid_at')));
                }
            }

            if ($invoice->status === 'paid') {
                $invoice->update(['paid_at' => $invoice->payments()->max('paid_at')]);
            }

            // Keep a backfilled month's still-unpaid commission on the
            // corrected payment date, so payroll books it in the right month.
            if ($payment->is_history && $invoice->status === 'paid') {
                Commission::query()
                    ->where('invoice_id', $invoice->id)
                    ->where('is_history', true)
                    ->where('status', 'pending')
                    ->update(['created_at' => $invoice->paid_at]);
            }

            if ($payment->cash_deposit_id !== null) {
                $this->cashDeposits->recalculate($payment->cash_deposit_id);
            }

            Log::info('Payment corrected', [
                'payment_id' => $payment->id,
                'editor_id' => $editor?->id,
                'before' => $before,
                'after' => $payment->only(['method', 'held_by', 'collector_id', 'reference', 'paid_at', 'amount']),
            ]);

            return $payment;
        });
    }

    /**
     * Remove a cash/transfer payment (e.g. one a collector entered by
     * mistake), also once it was handed in. If the invoice is no longer
     * fully covered afterwards it goes back to unpaid and the commissions
     * its settlement earned are revoked; the setoran it was in is
     * re-totalled. Refused only once one of those commissions was already
     * paid out to the sales.
     */
    public function deletePayment(Payment $payment, ?User $editor = null): void
    {
        DB::transaction(function () use ($payment, $editor) {
            $payment = Payment::lockForUpdate()->findOrFail($payment->id);
            $this->assertPaymentIsCorrectable($payment);

            $invoice = Invoice::lockForUpdate()->findOrFail($payment->invoice_id);

            if ($payment->is_history) {
                $commissions = Commission::where('invoice_id', $invoice->id)->get();
                $removableHistory = $commissions->every(fn (Commission $commission): bool => $commission->is_history && $commission->status === 'pending');

                if (! $removableHistory) {
                    throw ValidationException::withMessages([
                        'payment' => 'Komisi dari pembayaran riwayat ini sudah dibayar ke sales, tidak bisa dihapus.',
                    ]);
                }
            }

            $payment->delete();

            $totalPaid = (float) $invoice->payments()->sum('amount');

            if ($invoice->status === 'paid' && round($totalPaid, 2) < round((float) $invoice->amount, 2)) {
                $invoice->update(['status' => 'unpaid', 'paid_at' => null]);

                if (! $payment->is_history) {
                    $this->revokeSettlementCommissions($invoice);
                }
            }

            if ($payment->is_history) {
                $this->recreditHistory($invoice->client);
            }

            if ($payment->cash_deposit_id !== null) {
                $this->cashDeposits->recalculate($payment->cash_deposit_id);
            }

            if ($payment->transfer_proof_path !== null) {
                $this->forgetProofIfUnused($payment->transfer_proof_path);
            }

            Log::info('Payment deleted', [
                'payment_id' => $payment->id,
                'invoice_id' => $invoice->id,
                'editor_id' => $editor?->id,
                'payment' => $payment->only(['method', 'collector_id', 'amount', 'paid_at', 'cash_deposit_id', 'deposited_at']),
            ]);
        });
    }

    /**
     * A batch of months paid in one transfer shares one proof file, so it is
     * only removed once the last payment pointing at it is gone.
     */
    private function forgetProofIfUnused(string $path): void
    {
        DB::afterCommit(function () use ($path): void {
            if (! Payment::query()->where('transfer_proof_path', $path)->exists()) {
                Storage::disk(Payment::PROOF_DISK)->delete($path);
            }
        });
    }

    /**
     * Undo the commissions credited when an invoice was settled: its own
     * monthly ones, plus the client's first-join one when this was the only
     * paid invoice (that's what triggered it). Refused if any of them was
     * already paid out, since the money can't be taken back automatically.
     */
    private function revokeSettlementCommissions(Invoice $invoice, string $field = 'payment'): void
    {
        $clientHasOtherPaidInvoice = Invoice::query()
            ->where('client_id', $invoice->client_id)
            ->where('status', 'paid')
            ->whereKeyNot($invoice->id)
            ->exists();

        $commissions = Commission::query()
            ->where(fn ($query) => $query
                ->where('invoice_id', $invoice->id)
                ->when(! $clientHasOtherPaidInvoice, fn ($query) => $query->orWhere(fn ($query) => $query
                    ->where('client_id', $invoice->client_id)
                    ->where('type', 'first_join')
                    ->where('is_history', false))))
            ->lockForUpdate()
            ->get();

        if ($commissions->contains('status', 'paid')) {
            throw ValidationException::withMessages([
                $field => 'Komisi sales dari pembayaran ini sudah dicairkan, tidak bisa dihapus atau dikurangi.',
            ]);
        }

        Commission::whereKey($commissions->modelKeys())->delete();
    }

    /**
     * After a backfilled payment is removed, redo the client's history
     * commissions so "which month was the first payment" stays right. Only
     * possible while none of them has been paid out yet; otherwise just the
     * removed month's own (still unpaid) commissions are dropped.
     */
    private function recreditHistory(Client $client): void
    {
        $history = Commission::query()
            ->where('client_id', $client->id)
            ->where('is_history', true);

        $unpaidInvoiceIds = Invoice::query()
            ->where('client_id', $client->id)
            ->where('status', '!=', 'paid')
            ->pluck('id');

        if ((clone $history)->where('status', 'paid')->exists()) {
            (clone $history)->where('status', 'pending')->whereIn('invoice_id', $unpaidInvoiceIds)->delete();

            return;
        }

        (clone $history)->delete();

        $this->commissionService->creditHistory($client);
    }

    /**
     * What an admin may still correct: any cash/transfer payment, handed in
     * or not. Online (Midtrans) payments mirror the gateway and stay as-is.
     */
    private function assertPaymentIsCorrectable(Payment $payment): void
    {
        if (! in_array($payment->method, Payment::HELD_METHODS, true)) {
            throw ValidationException::withMessages([
                'payment' => 'Pembayaran online (Midtrans) tidak bisa diubah atau dihapus.',
            ]);
        }
    }

    /**
     * A new amount must be positive and, with the invoice's other payments,
     * not pay more than the invoice. A backfilled (history) payment's amount
     * is tied to its history commissions: delete and re-enter it instead.
     */
    private function assertAmountIsCorrectable(Payment $payment, Invoice $invoice, float $amount, float $otherPayments): void
    {
        if ($payment->is_history) {
            throw ValidationException::withMessages([
                'amount' => 'Nominal pembayaran riwayat tidak bisa diubah. Hapus lalu input ulang.',
            ]);
        }

        $maximum = round((float) $invoice->amount - $otherPayments, 2);

        if ($amount <= 0 || $amount > $maximum) {
            throw ValidationException::withMessages([
                'amount' => 'Nominal harus lebih dari 0 dan maksimal Rp'.number_format(max(0, $maximum), 0, ',', '.').' (sisa tagihan).',
            ]);
        }
    }

    /**
     * @param  string  $field  The form field the error is reported on.
     */
    private function assertPaymentIsManageable(Payment $payment, string $field = 'payment'): void
    {
        if (! in_array($payment->method, ['cash', 'transfer'], true)) {
            throw ValidationException::withMessages([
                $field => 'Pembayaran online (Midtrans) tidak bisa diubah atau dihapus.',
            ]);
        }

        if ($payment->deposited_at !== null) {
            throw ValidationException::withMessages([
                $field => 'Pembayaran ini sudah disetor ke kantor, tidak bisa diubah atau dihapus.',
            ]);
        }

        if ($payment->cash_deposit_id !== null) {
            throw ValidationException::withMessages([
                $field => 'Pembayaran ini sedang dalam setoran yang menunggu verifikasi, tidak bisa diubah atau dihapus.',
            ]);
        }
    }

    /**
     * Flip an invoice to "paid" (and credit commission) only once its
     * payments actually cover its full amount — a partial cash payment
     * leaves it unpaid, i.e. it carries over as arrears.
     */
    private function settleIfCovered(Invoice $invoice, ?Carbon $paidAt = null): void
    {
        if ($invoice->status === 'paid') {
            return;
        }

        $totalPaid = (float) $invoice->payments()->sum('amount');

        if (round($totalPaid, 2) < round((float) $invoice->amount, 2)) {
            return;
        }

        $invoice->update([
            'status' => 'paid',
            'paid_at' => $paidAt ?? Carbon::now(),
        ]);

        $this->commissionService->creditMonthly($invoice);

        // The "first join" commission is postpaid: it's only credited once
        // the client's very first invoice is actually settled, not at
        // signup — this is that invoice exactly when no other one is paid.
        if ($this->commissionService->isFirstInvoice($invoice)) {
            $this->commissionService->creditFirstJoin($invoice->client, $invoice);
        }
    }
}
