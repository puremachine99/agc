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
        Schema::table('work_order_details', function (Blueprint $table) {
            $table->unsignedTinyInteger('port_number')->nullable()->after('odp_id');
            $table->decimal('cable_used_m', 6, 2)->nullable()->after('port_number');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('work_order_details', function (Blueprint $table) {
            $table->dropColumn(['port_number', 'cable_used_m']);
        });
    }
};
