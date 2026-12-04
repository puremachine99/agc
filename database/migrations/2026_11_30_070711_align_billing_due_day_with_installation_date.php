<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Bills now fall due on the day of installation (installed 20 Jan, first bill
 * due 20 Feb) instead of a separately chosen day. Existing clients get the
 * day of their installation date; invoices already issued keep their date.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('clients')
            ->whereNotNull('joined_at')
            ->orderBy('id')
            ->select(['id', 'joined_at', 'billing_due_day'])
            ->chunkById(500, function ($clients): void {
                foreach ($clients as $client) {
                    $day = Carbon::parse($client->joined_at)->day;

                    if ((int) $client->billing_due_day !== $day) {
                        DB::table('clients')->where('id', $client->id)->update(['billing_due_day' => $day]);
                    }
                }
            });
    }

    /**
     * The previous due days are not kept, so there is nothing to restore.
     */
    public function down(): void
    {
        //
    }
};
