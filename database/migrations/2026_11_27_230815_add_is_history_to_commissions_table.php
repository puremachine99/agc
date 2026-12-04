<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Marks commissions credited from payments backfilled through "Input
 * Riwayat" (data carried over from the company spreadsheet), so payroll can
 * track them apart and settle them as already paid outside the app.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('commissions', function (Blueprint $table) {
            $table->boolean('is_history')->default(false)->after('status');
            $table->index(['is_history', 'status']);
        });
    }

    public function down(): void
    {
        Schema::table('commissions', function (Blueprint $table) {
            $table->dropIndex(['is_history', 'status']);
            $table->dropColumn('is_history');
        });
    }
};
