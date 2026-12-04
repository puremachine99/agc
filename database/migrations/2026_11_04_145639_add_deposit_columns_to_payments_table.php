<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tracks when cash a collector received was actually handed over to the
 * office, and which admin received it — the basis for reconciling setoran.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->timestamp('deposited_at')->nullable()->after('paid_at');
            $table->foreignId('deposit_received_by')->nullable()->after('deposited_at')
                ->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('deposit_received_by');
            $table->dropColumn('deposited_at');
        });
    }
};
