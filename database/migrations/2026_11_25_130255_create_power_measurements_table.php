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
        Schema::create('power_measurements', function (Blueprint $table) {
            $table->id();
            $table->morphs('measurable');
            $table->decimal('power_dbm', 6, 2);
            $table->unsignedSmallInteger('wavelength_nm')->nullable();
            $table->dateTime('measured_at');
            $table->foreignId('measured_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['measurable_type', 'measurable_id', 'measured_at'], 'power_measurements_measurable_measured_at_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('power_measurements');
    }
};
