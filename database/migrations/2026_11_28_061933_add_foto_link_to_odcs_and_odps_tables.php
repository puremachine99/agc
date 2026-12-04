<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A photo of where the ODC/ODP box hangs, so a teknisi in the field can
     * tell which box is which.
     */
    public function up(): void
    {
        Schema::table('odcs', function (Blueprint $table) {
            $table->string('foto_link')->nullable()->after('address');
        });

        Schema::table('odps', function (Blueprint $table) {
            $table->string('foto_link')->nullable()->after('address');
        });
    }

    public function down(): void
    {
        Schema::table('odcs', function (Blueprint $table) {
            $table->dropColumn('foto_link');
        });

        Schema::table('odps', function (Blueprint $table) {
            $table->dropColumn('foto_link');
        });
    }
};
