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
            $table->string('splitter_plc')->nullable()->after('splitter_ratio');
            $table->decimal('output_db', 5, 2)->nullable()->after('input_db');
            $table->decimal('next_db', 5, 2)->nullable()->after('output_db');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('odcs', function (Blueprint $table) {
            $table->dropColumn(['splitter_plc', 'output_db', 'next_db']);
        });
    }
};
