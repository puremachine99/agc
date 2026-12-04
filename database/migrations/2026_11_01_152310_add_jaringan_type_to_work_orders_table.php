<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Add the "jaringan" (pembukaan jaringan / tarik kabel) work order type,
     * which is not tied to a single client.
     */
    public function up(): void
    {
        Schema::table('work_orders', function (Blueprint $table) {
            $table->enum('type', ['maintenance', 'psb', 'jaringan'])->change();
            $table->foreignId('client_id')->nullable()->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('work_orders', function (Blueprint $table) {
            $table->enum('type', ['maintenance', 'psb'])->change();
            $table->foreignId('client_id')->nullable(false)->change();
        });
    }
};
