<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A mandatory line with nothing spent is an unpaid bill, not a saving.
     * Existing lines of the fixed expense categories start as mandatory.
     */
    public function up(): void
    {
        Schema::table('budget_items', function (Blueprint $table) {
            $table->boolean('is_mandatory')->default(false)->after('direction');
        });

        DB::table('budget_items')
            ->whereIn('category', DB::table('expense_categories')->where('group', 'fixed')->pluck('key'))
            ->update(['is_mandatory' => true]);
    }

    public function down(): void
    {
        Schema::table('budget_items', function (Blueprint $table) {
            $table->dropColumn('is_mandatory');
        });
    }
};
