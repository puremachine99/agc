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
        Schema::table('invoices', function (Blueprint $table) {
            $table->renameColumn('midtrans_order_id', 'gateway_order_id');
            $table->renameColumn('midtrans_snap_token', 'gateway_token');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->renameColumn('gateway_order_id', 'midtrans_order_id');
            $table->renameColumn('gateway_token', 'midtrans_snap_token');
        });
    }
};
