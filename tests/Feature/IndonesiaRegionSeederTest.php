<?php

use Database\Seeders\IndonesiaRegionSeeder;
use Illuminate\Support\Facades\DB;

test('indonesia region seeder imports every level from indonesia.sql', function () {
    (new IndonesiaRegionSeeder)->run();

    expect(DB::table('provinces')->count())->toBe(34)
        ->and(DB::table('regencies')->count())->toBe(514)
        ->and(DB::table('districts')->count())->toBe(7215)
        ->and(DB::table('villages')->count())->toBe(80534);

    expect(DB::table('provinces')->where('id', '11')->value('name'))->toBe('ACEH')
        ->and(DB::table('districts')->where('id', '1204070')->first())
        ->regency_id->toBe('1204')
        ->name->toBe('BARUS');

    // Desa Gledug (Kec. Sanankulon) was missing from the original dump.
    expect(DB::table('villages')->where('id', '3505180008')->first())
        ->district_id->toBe('3505180')
        ->name->toBe('GLEDUG');

    // Desa Sumber (Kec. Sanankulon) was added to the dump by hand.
    expect(DB::table('villages')->where('id', '3505180011')->first())
        ->district_id->toBe('3505180')
        ->name->toBe('SUMBER');

    // The dump repeats two village codes; the first name wins.
    expect(DB::table('villages')->where('id', '9107182005')->value('name'))->toBe('KAMLIN');

    // MySQL-style `\'` escapes in the dump must come out as a plain apostrophe.
    expect(DB::table('villages')->where('id', '6101080001')->value('name'))->toBe("SEBUNGA'");
});

test('indonesia region seeder can be re-run without duplicating rows', function () {
    $fixture = tempnam(sys_get_temp_dir(), 'regions');

    file_put_contents($fixture, implode("\n", [
        'INSERT INTO `provinces` VALUES',
        "  ('11', 'ACEH');",
        'INSERT INTO `regencies` VALUES',
        "  ('1101', '11', 'KABUPATEN SIMEULUE');",
        'INSERT INTO `districts` VALUES',
        "  ('1101010', '1101', 'TEUPAH SELATAN');",
        'INSERT INTO `villages` VALUES',
        "  ('1101010001', '1101010', 'LATIUNG'),",
        "  ('1101010002', '1101010', 'LABUHAN BAJAU\\'');",
    ]));

    (new IndonesiaRegionSeeder($fixture))->run();
    (new IndonesiaRegionSeeder($fixture))->run();

    unlink($fixture);

    expect(DB::table('provinces')->count())->toBe(1)
        ->and(DB::table('villages')->count())->toBe(2)
        ->and(DB::table('villages')->where('id', '1101010002')->value('name'))->toBe("LABUHAN BAJAU'");
});
