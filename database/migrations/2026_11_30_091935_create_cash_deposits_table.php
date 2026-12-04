<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One setoran: money a collector hands over to the office (by transfer with
 * a proof, or cash in person), covering a set of payments they took. It
 * waits for an admin to verify it; approving stamps its payments as
 * deposited, rejecting releases them back into the collector's hands.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cash_deposits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('collector_id')->nullable()->constrained('users')->nullOnDelete();
            $table->enum('method', ['transfer', 'cash']);
            $table->decimal('amount', 12, 2);
            $table->unsignedInteger('payments_count')->default(0);
            $table->string('proof_path')->nullable();
            $table->text('notes')->nullable();
            $table->enum('status', ['pending', 'approved', 'rejected'])->default('pending');
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('review_note')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
            $table->index(['collector_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cash_deposits');
    }
};
