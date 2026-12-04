<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The admin picks what a job needs (repairs, and extra equipment such as a
 * router or LAN cable) so the teknisi knows what to bring. A modem swap
 * demands the new modem's serial number; the old one is kept on the job.
 * Default options come from DamageItemSeeder.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('damage_items', function (Blueprint $table) {
            $table->string('category', 20)->default('repair')->after('name');
            $table->boolean('requires_modem_sn')->default(false)->after('category');
        });

        Schema::table('work_order_details', function (Blueprint $table) {
            $table->string('previous_modem_sn')->nullable()->after('modem_sn');
        });

        DB::table('damage_items')->whereRaw("lower(name) like '%ganti modem%'")->update(['requires_modem_sn' => true]);
    }

    public function down(): void
    {
        Schema::table('work_order_details', function (Blueprint $table) {
            $table->dropColumn('previous_modem_sn');
        });

        Schema::table('damage_items', function (Blueprint $table) {
            $table->dropColumn(['category', 'requires_modem_sn']);
        });
    }
};
