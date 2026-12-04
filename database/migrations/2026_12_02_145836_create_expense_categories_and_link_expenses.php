<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Expense categories move from code to a table the admin can extend, in
 * three groups: fixed (monthly running costs), per client (what one
 * installation or lent device cost) and other. An expense may name the
 * client and the work order it belongs to, and a work order option (a
 * modem, a lent router) can say which category its price is booked under.
 */
return new class extends Migration
{
    /** @var list<array{key: string, name: string, group: string}> */
    private const DEFAULTS = [
        ['key' => 'bandwidth', 'name' => 'Bandwidth / Upstream', 'group' => 'fixed'],
        ['key' => 'bulanan_bank', 'name' => 'Bulanan Bank', 'group' => 'fixed'],
        ['key' => 'sewa', 'name' => 'Sewa', 'group' => 'fixed'],
        ['key' => 'gaji', 'name' => 'Gaji Karyawan & Freelance', 'group' => 'fixed'],
        ['key' => 'perawatan_alat', 'name' => 'Perawatan Alat', 'group' => 'fixed'],
        ['key' => 'listrik', 'name' => 'Listrik', 'group' => 'fixed'],
        ['key' => 'modem', 'name' => 'Modem', 'group' => 'per_client'],
        ['key' => 'adaptor', 'name' => 'Adaptor', 'group' => 'per_client'],
        ['key' => 'kabel', 'name' => 'Kabel', 'group' => 'per_client'],
        ['key' => 'patchcord', 'name' => 'Patchcord', 'group' => 'per_client'],
        ['key' => 'sleeve', 'name' => 'Sleeve', 'group' => 'per_client'],
        ['key' => 'bandwidth_client', 'name' => 'Bandwidth per Client', 'group' => 'per_client'],
        ['key' => 'perangkat_dipinjamkan', 'name' => 'Perangkat Dipinjamkan (router, kabel LAN, power bank)', 'group' => 'per_client'],
        ['key' => 'perangkat', 'name' => 'Perangkat & Material', 'group' => 'other'],
        ['key' => 'transportasi', 'name' => 'Transportasi', 'group' => 'other'],
        ['key' => 'lainnya', 'name' => 'Lainnya', 'group' => 'other'],
    ];

    public function up(): void
    {
        Schema::create('expense_categories', function (Blueprint $table) {
            $table->id();
            $table->string('key', 50)->unique();
            $table->string('name');
            $table->string('group', 20)->default('other');
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        foreach (self::DEFAULTS as $order => $category) {
            DB::table('expense_categories')->insert([
                ...$category,
                'sort_order' => $order,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        Schema::table('expenses', function (Blueprint $table) {
            $table->foreignId('client_id')->nullable()->after('category')->constrained()->nullOnDelete();
            $table->foreignId('work_order_id')->nullable()->after('client_id')->constrained()->nullOnDelete();
        });

        Schema::table('damage_items', function (Blueprint $table) {
            $table->string('expense_category', 50)->nullable()->after('requires_modem_sn');
        });

        $bookings = [
            'ganti modem' => 'modem',
            'ganti adaptor' => 'adaptor',
            'router tambahan' => 'perangkat_dipinjamkan',
            'kabel lan' => 'perangkat_dipinjamkan',
            'power bank modem' => 'perangkat_dipinjamkan',
        ];

        foreach ($bookings as $name => $key) {
            DB::table('damage_items')->whereRaw('lower(name) = ?', [$name])->update(['expense_category' => $key]);
        }
    }

    public function down(): void
    {
        Schema::table('damage_items', function (Blueprint $table) {
            $table->dropColumn('expense_category');
        });

        Schema::table('expenses', function (Blueprint $table) {
            $table->dropConstrainedForeignId('work_order_id');
            $table->dropConstrainedForeignId('client_id');
        });

        Schema::dropIfExists('expense_categories');
    }
};
