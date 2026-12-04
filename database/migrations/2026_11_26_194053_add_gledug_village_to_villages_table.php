<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const VILLAGE_ID = '3505180008';

    private const DISTRICT_ID = '3505180';

    /**
     * The bundled wilayah dump left out Desa Gledug (Kec. Sanankulon, Kab.
     * Blitar). The dump now has it; this adds it to databases already seeded
     * from the old dump. Skipped when the region tables are still empty.
     */
    public function up(): void
    {
        if (! DB::table('districts')->where('id', self::DISTRICT_ID)->exists()) {
            return;
        }

        DB::table('villages')->insertOrIgnore([
            'id' => self::VILLAGE_ID,
            'district_id' => self::DISTRICT_ID,
            'name' => 'GLEDUG',
        ]);
    }

    public function down(): void
    {
        DB::table('villages')->where('id', self::VILLAGE_ID)->delete();
    }
};
