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
        Schema::table('odp_ports', function (Blueprint $table) {
            $table->text('client_address')->nullable()->after('label');
            $table->decimal('latitude', 10, 7)->nullable()->after('client_address');
            $table->decimal('longitude', 10, 7)->nullable()->after('latitude');
            $table->string('foto_link')->nullable()->after('longitude');
            $table->decimal('cable_brought_m', 6, 2)->nullable()->after('foto_link');
            $table->decimal('cable_remaining_m', 6, 2)->nullable()->after('cable_brought_m');
            $table->decimal('cable_used_m', 6, 2)->nullable()->after('cable_remaining_m');
            $table->text('splice_notes')->nullable()->after('cable_used_m');
            $table->decimal('cable_loss_db', 5, 2)->nullable()->after('splice_notes');
            $table->decimal('final_power_db', 5, 2)->nullable()->after('cable_loss_db');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('odp_ports', function (Blueprint $table) {
            $table->dropColumn([
                'client_address',
                'latitude',
                'longitude',
                'foto_link',
                'cable_brought_m',
                'cable_remaining_m',
                'cable_used_m',
                'splice_notes',
                'cable_loss_db',
                'final_power_db',
            ]);
        });
    }
};
