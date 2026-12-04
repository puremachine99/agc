<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Expense categories now live in the expense_categories table and the admin
 * can add their own (pajak, bulanan_bank, modem, ...), but expenses.category
 * was still the original enum of seven fixed keys: saving any other category
 * failed with "Data truncated for column 'category'". It becomes a plain
 * string holding the category key; existing values are kept as they are.
 */
return new class extends Migration
{
    /** The keys the original enum allowed. */
    private const LEGACY_KEYS = ['bandwidth', 'gaji', 'perangkat', 'listrik', 'transportasi', 'sewa', 'lainnya'];

    public function up(): void
    {
        Schema::table('expenses', function (Blueprint $table) {
            $table->string('category', 50)->change();
        });
    }

    /**
     * Expenses under a category the enum doesn't know go back to "lainnya".
     */
    public function down(): void
    {
        DB::table('expenses')->whereNotIn('category', self::LEGACY_KEYS)->update(['category' => 'lainnya']);

        Schema::table('expenses', function (Blueprint $table) {
            $table->enum('category', self::LEGACY_KEYS)->change();
        });
    }
};
