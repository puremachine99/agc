<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A package with no sales_id is a general package every sales can sell;
     * otherwise it belongs to that sales' own pricelist.
     */
    public function up(): void
    {
        Schema::table('packages', function (Blueprint $table) {
            $table->foreignId('sales_id')->nullable()->after('id')->constrained('sales')->nullOnDelete();
            $table->unsignedInteger('speed_mbps')->nullable()->after('name');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('packages', function (Blueprint $table) {
            $table->dropConstrainedForeignId('sales_id');
            $table->dropColumn('speed_mbps');
        });
    }
};
