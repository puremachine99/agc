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
            $table->dropColumn(['pon_olt', 'odc', 'odp', 'power_redaman']);
        });

        Schema::table('work_order_details', function (Blueprint $table) {
            $table->foreignId('odp_id')->nullable()->after('work_order_id')->constrained('odps')->nullOnDelete();
            $table->decimal('power_redaman', 5, 2)->nullable()->after('foto_link');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('work_order_details', function (Blueprint $table) {
            $table->dropConstrainedForeignId('odp_id');
            $table->dropColumn('power_redaman');
        });

        Schema::table('work_order_details', function (Blueprint $table) {
            $table->string('pon_olt')->nullable();
            $table->string('odc')->nullable();
            $table->string('odp')->nullable();
            $table->string('power_redaman')->nullable();
        });
    }
};
