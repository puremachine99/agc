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
        Schema::table('odcs', function (Blueprint $table) {
            $table->unsignedTinyInteger('pon_port')->nullable()->after('olt_id');
            $table->string('splitter_ratio')->nullable()->after('capacity_ports');
            $table->decimal('input_db', 5, 2)->nullable()->after('splitter_ratio');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('odcs', function (Blueprint $table) {
            $table->dropColumn(['pon_port', 'splitter_ratio', 'input_db']);
        });
    }
};
