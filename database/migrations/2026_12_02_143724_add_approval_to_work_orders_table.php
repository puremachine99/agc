<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A teknisi no longer closes a work order: marking it done sends it to the
 * office ("menunggu ACC"), where an admin approves it (clear) or sends it
 * back with a note (belum clear).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('work_orders', function (Blueprint $table) {
            $table->enum('status', ['pending', 'in_progress', 'awaiting_approval', 'completed', 'cancelled'])->default('pending')->change();
            $table->text('review_note')->nullable()->after('notes');
            $table->foreignId('reviewed_by')->nullable()->after('review_note')->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable()->after('reviewed_by');
        });
    }

    public function down(): void
    {
        DB::table('work_orders')->where('status', 'awaiting_approval')->update(['status' => 'in_progress']);

        Schema::table('work_orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('reviewed_by');
            $table->dropColumn(['review_note', 'reviewed_at']);
            $table->enum('status', ['pending', 'in_progress', 'completed', 'cancelled'])->default('pending')->change();
        });
    }
};
