<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Marks payments backfilled by an admin ("Input Riwayat"). This used to be
 * inferred from a missing collector_id, which no longer holds now that a
 * history entry can name the collector who actually collected it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->boolean('is_history')->default(false)->after('reference');
        });

        DB::table('payments')
            ->whereNull('collector_id')
            ->whereIn('method', ['cash', 'transfer'])
            ->update(['is_history' => true]);
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropColumn('is_history');
        });
    }
};
