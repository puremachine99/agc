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
        DB::table('clients')
            ->whereNotNull('foto_link')
            ->orderBy('id')
            ->each(function (object $client): void {
                DB::table('client_photos')->insert([
                    'client_id' => $client->id,
                    'foto_link' => $client->foto_link,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            });

        Schema::table('clients', function (Blueprint $table) {
            $table->dropColumn('foto_link');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('clients', function (Blueprint $table) {
            $table->string('foto_link')->nullable()->after('router_ip');
        });
    }
};
