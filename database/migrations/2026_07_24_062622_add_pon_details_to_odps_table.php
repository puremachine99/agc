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
        Schema::table('odps', function (Blueprint $table) {
            $table->foreignId('parent_odp_id')->nullable()->after('odc_id')->constrained('odps')->nullOnDelete();
            $table->string('splitter_ratio')->nullable()->after('capacity_ports');
            $table->decimal('input_db', 5, 2)->nullable()->after('splitter_ratio');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('odps', function (Blueprint $table) {
            $table->dropConstrainedForeignId('parent_odp_id');
            $table->dropColumn(['splitter_ratio', 'input_db']);
        });
    }
};
