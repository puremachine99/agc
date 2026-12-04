<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('sales_commission_rules', function (Blueprint $table) {
            $table->boolean('monthly_from_second_payment')->default(false)->after('monthly_amount');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('sales_commission_rules', function (Blueprint $table) {
            $table->dropColumn('monthly_from_second_payment');
        });
    }
};
