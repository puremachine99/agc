<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (DB::connection()->getDriverName() === 'sqlite') {
            Schema::table('payments', function (Blueprint $table) {
                $table->dropColumn('method');
            });

            Schema::table('payments', function (Blueprint $table) {
                $table->enum('method', ['midtrans', 'cash', 'transfer']);
            });

            return;
        }

        DB::statement("ALTER TABLE payments MODIFY COLUMN method ENUM('midtrans', 'cash', 'transfer') NOT NULL");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (DB::connection()->getDriverName() === 'sqlite') {
            Schema::table('payments', function (Blueprint $table) {
                $table->dropColumn('method');
            });

            Schema::table('payments', function (Blueprint $table) {
                $table->enum('method', ['midtrans', 'cash']);
            });

            return;
        }

        DB::statement("ALTER TABLE payments MODIFY COLUMN method ENUM('midtrans', 'cash') NOT NULL");
    }
};
