<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The day a bill is planned to be collected when it was moved off its due
 * date after a failed visit. Empty means it is collected on the due date.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->date('collect_on')->nullable()->after('due_date');
            $table->index(['status', 'collect_on']);
        });
    }

    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropIndex(['status', 'collect_on']);
            $table->dropColumn('collect_on');
        });
    }
};
