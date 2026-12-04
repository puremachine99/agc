<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Per-box override of how many connectors and fusion splices the signal
 * passes through on its way into the box's first splitter. NULL means "use
 * the defaults from config/pon.php".
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['odcs', 'odps'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->unsignedTinyInteger('connector_count')->nullable()->after('feeder_cable_m');
                $table->unsignedTinyInteger('splice_count')->nullable()->after('connector_count');
            });
        }
    }

    public function down(): void
    {
        foreach (['odcs', 'odps'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->dropColumn(['connector_count', 'splice_count']);
            });
        }
    }
};
