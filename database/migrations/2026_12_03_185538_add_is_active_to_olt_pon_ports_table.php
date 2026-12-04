<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * An OLT now lists every PON it has (e.g. 4 PON = 4 rows). Unused PONs
     * are kept as inactive rows without a measured output power.
     */
    public function up(): void
    {
        Schema::table('olt_pon_ports', function (Blueprint $table) {
            $table->boolean('is_active')->default(true)->after('pon_number');
            $table->decimal('output_power_dbm', 5, 2)->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('olt_pon_ports', function (Blueprint $table) {
            $table->dropColumn('is_active');
        });
    }
};
