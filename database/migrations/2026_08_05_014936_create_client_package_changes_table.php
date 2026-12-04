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
        Schema::create('client_package_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained('clients')->cascadeOnDelete();
            $table->foreignId('old_package_id')->nullable()->constrained('packages')->nullOnDelete();
            $table->decimal('old_price', 12, 2)->nullable();
            $table->foreignId('new_package_id')->constrained('packages')->restrictOnDelete();
            $table->decimal('new_price', 12, 2);
            $table->unsignedTinyInteger('effective_month');
            $table->unsignedSmallInteger('effective_year');
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('note')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('client_package_changes');
    }
};
