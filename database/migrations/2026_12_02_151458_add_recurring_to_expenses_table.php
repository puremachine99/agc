<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Monthly running costs (bandwidth, rent, bank fees, salaries) are entered
 * once and marked as recurring; each month they are copied over with one
 * click instead of being typed again. A copy points at the expense it came
 * from, so the same month is never filled twice.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('expenses', function (Blueprint $table) {
            $table->boolean('is_recurring')->default(false)->after('description');
            $table->foreignId('recurring_source_id')->nullable()->after('is_recurring')
                ->constrained('expenses')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('expenses', function (Blueprint $table) {
            $table->dropConstrainedForeignId('recurring_source_id');
            $table->dropColumn('is_recurring');
        });
    }
};
