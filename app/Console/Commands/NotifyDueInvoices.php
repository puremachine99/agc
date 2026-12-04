<?php

namespace App\Console\Commands;

use App\Models\Invoice;
use App\Models\User;
use App\Notifications\InvoiceDueSoonDigest;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

#[Signature('billing:notify-due-invoices')]
#[Description('Send each collector a daily digest of their assigned invoices to collect within 3 days or already late.')]
class NotifyDueInvoices extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $dueSoon = Invoice::query()
            ->where('status', '!=', 'paid')
            ->where('amount', '>', 0)
            // On its collection date: a bill moved after a failed visit
            // waits for the agreed day.
            ->whereRaw('date(coalesce(collect_on, due_date)) <= ?', [Carbon::today()->addDays(3)->toDateString()])
            ->whereHas('client.collectorList', fn ($query) => $query->whereNotNull('collector_id'))
            ->with('client.collectorList')
            ->get(['id', 'client_id', 'amount']);

        $byCollector = $dueSoon->groupBy(fn (Invoice $invoice) => $invoice->client->collectorList->collector_id);

        foreach ($byCollector as $collectorId => $invoices) {
            $collector = User::find($collectorId);

            $collector?->notify(new InvoiceDueSoonDigest(
                $invoices->count(),
                (float) $invoices->sum('amount'),
            ));
        }

        $this->info("Notified {$byCollector->count()} collector(s) about {$dueSoon->count()} due invoice(s).");

        return self::SUCCESS;
    }
}
