<?php

use App\Services\SplitterChain;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Replaces the fixed "tap + ratio" pair per box with a free multi-stage
 * splitter chain (`splitters`), records which parent output feeds the box
 * (`feed_output`) and the feeder cable length from that parent.
 * Existing splitter_ratio / splitter_plc values — including free-text ones
 * like "1:2 → 1:4 (lokal)" — are converted into the new chain.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['odcs', 'odps'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->json('splitters')->nullable()->after('splitter_plc');
                $table->json('splitter_powers')->nullable()->after('next_db');
                $table->string('feed_output', 10)->nullable()->after('splitters');
                $table->decimal('feeder_cable_m', 8, 2)->nullable()->after('feed_output');
            });

            DB::table($tableName)->orderBy('id')->each(function (object $row) use ($tableName) {
                $splitters = SplitterChain::fromLegacy($row->splitter_ratio, $row->splitter_plc);

                DB::table($tableName)->where('id', $row->id)->update([
                    'splitters' => json_encode($splitters),
                    ...SplitterChain::legacySummary($splitters),
                ]);
            });
        }
    }

    public function down(): void
    {
        foreach (['odcs', 'odps'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->dropColumn(['splitters', 'splitter_powers', 'feed_output', 'feeder_cable_m']);
            });
        }
    }
};
