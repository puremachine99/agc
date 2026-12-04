<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Work order costs are no longer estimated from fixed tariffs. The admin
 * enters what the job really cost in labour: a freelance teknisi's fee, or
 * an own teknisi's overtime (if any); it is booked to Finance when the job
 * closes. A new line (jalur baru) points at its destination on the map with
 * a note.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('teknisi', function (Blueprint $table) {
            $table->string('employment', 20)->default('employee')->after('type');
        });

        Schema::table('work_orders', function (Blueprint $table) {
            $table->decimal('labor_cost', 12, 2)->nullable()->after('planned_cable_m');
            $table->decimal('route_latitude', 10, 7)->nullable()->after('labor_cost');
            $table->decimal('route_longitude', 10, 7)->nullable()->after('route_latitude');
            $table->text('route_note')->nullable()->after('route_longitude');
        });
    }

    public function down(): void
    {
        Schema::table('work_orders', function (Blueprint $table) {
            $table->dropColumn(['labor_cost', 'route_latitude', 'route_longitude', 'route_note']);
        });

        Schema::table('teknisi', function (Blueprint $table) {
            $table->dropColumn('employment');
        });
    }
};
