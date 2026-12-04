<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A JB (joint box) holds a splice in the feeder cable that runs into an
     * ODC, so on the topology it sits between that ODC and the node above it.
     */
    public function up(): void
    {
        Schema::create('joint_boxes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('odc_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('code', 50)->unique();
            $table->string('name');
            $table->unsignedSmallInteger('core_count');
            $table->string('cable_color', 20)->nullable();
            $table->json('core_colors')->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->double('diagram_x')->nullable();
            $table->double('diagram_y')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('joint_boxes');
    }
};
