<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Bank accounts clients transfer into, saved once so a payment only picks
 * one: the office's (admin) accounts and a collector's own accounts.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_accounts', function (Blueprint $table) {
            $table->id();
            $table->string('owner_type', 20);
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('bank', 100);
            $table->string('account_number', 50);
            $table->string('account_name', 150);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['owner_type', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_accounts');
    }
};
