<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * How a payout was settled: "transfer" (bank payroll from this app) or
 * "external" (imported-history commissions already paid outside the app).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('commission_payouts', function (Blueprint $table) {
            $table->string('method', 20)->default('transfer')->after('commissions_count');
        });
    }

    public function down(): void
    {
        Schema::table('commission_payouts', function (Blueprint $table) {
            $table->dropColumn('method');
        });
    }
};
