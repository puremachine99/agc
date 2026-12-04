<?php

namespace App\Console\Commands;

use App\Models\Client;
use App\Services\CommissionService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

#[Signature('commissions:credit-history')]
#[Description('Credit the sales commissions of payments entered through "Input Riwayat" that have none yet. Safe to run more than once.')]
class CreditHistoryCommissions extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(CommissionService $commissionService): int
    {
        $created = 0;
        $clients = 0;

        Client::query()
            ->whereHas('invoices.payments', fn ($query) => $query->where('is_history', true))
            ->chunkById(200, function ($chunk) use ($commissionService, &$created, &$clients): void {
                foreach ($chunk as $client) {
                    $count = DB::transaction(fn (): int => $commissionService->creditHistory($client));

                    if ($count > 0) {
                        $created += $count;
                        $clients++;
                    }
                }
            });

        $this->info("Credited {$created} history commission(s) for {$clients} client(s).");

        return self::SUCCESS;
    }
}
