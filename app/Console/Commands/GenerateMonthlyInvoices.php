<?php

namespace App\Console\Commands;

use App\Services\BillingService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

#[Signature('billing:generate-invoices {--month=} {--year=}')]
#[Description('Generate this period\'s invoice for every active client that does not already have one.')]
class GenerateMonthlyInvoices extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(BillingService $billingService): int
    {
        $month = (int) ($this->option('month') ?: Carbon::now()->month);
        $year = (int) ($this->option('year') ?: Carbon::now()->year);

        $created = $billingService->generateMonthlyInvoices($month, $year);

        $this->info("Generated {$created} invoice(s) for period {$month}/{$year}.");

        return self::SUCCESS;
    }
}
