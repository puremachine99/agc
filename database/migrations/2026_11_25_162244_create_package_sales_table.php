<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A package can now be shared by several sales. A package with no sales
     * attached is still a general package every sales can sell.
     */
    public function up(): void
    {
        Schema::create('package_sales', function (Blueprint $table) {
            $table->foreignId('package_id')->constrained()->cascadeOnDelete();
            $table->foreignId('sales_id')->constrained('sales')->cascadeOnDelete();
            $table->primary(['package_id', 'sales_id']);
        });

        DB::table('packages')
            ->whereNotNull('sales_id')
            ->orderBy('id')
            ->get(['id', 'sales_id'])
            ->each(fn (object $package) => DB::table('package_sales')->insert([
                'package_id' => $package->id,
                'sales_id' => $package->sales_id,
            ]));

        Schema::table('packages', function (Blueprint $table) {
            $table->dropConstrainedForeignId('sales_id');
        });
    }

    /**
     * Reverse the migrations. A shared package goes back to its first sales.
     */
    public function down(): void
    {
        Schema::table('packages', function (Blueprint $table) {
            $table->foreignId('sales_id')->nullable()->after('id')->constrained('sales')->nullOnDelete();
        });

        DB::table('package_sales')
            ->selectRaw('package_id, min(sales_id) as sales_id')
            ->groupBy('package_id')
            ->get()
            ->each(fn (object $row) => DB::table('packages')
                ->where('id', $row->package_id)
                ->update(['sales_id' => $row->sales_id]));

        Schema::dropIfExists('package_sales');
    }
};
