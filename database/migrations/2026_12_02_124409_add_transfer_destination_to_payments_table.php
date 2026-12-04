<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Where a collector's payment money sits (with the collector, who must hand
 * it in, or already with the admin) and, for a transfer, which account the
 * client paid into plus the proof. Existing payments stay with the collector.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->string('held_by', 20)->default('collector')->after('method');
            $table->string('transfer_bank')->nullable()->after('reference');
            $table->string('transfer_account_number')->nullable()->after('transfer_bank');
            $table->string('transfer_account_name')->nullable()->after('transfer_account_number');
            $table->string('transfer_proof_path')->nullable()->after('transfer_account_name');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->boolean('uses_admin_account')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('uses_admin_account');
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->dropColumn(['held_by', 'transfer_bank', 'transfer_account_number', 'transfer_account_name', 'transfer_proof_path']);
        });
    }
};
