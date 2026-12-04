<?php

namespace Database\Seeders;

use App\Models\Odc;
use App\Models\Olt;
use Illuminate\Database\Seeder;

/**
 * Seeds placeholder ODCs for the OLT-001 PON port recap shared from the
 * "Rekap PSB" WhatsApp group (last updated 18 April 2026):
 *
 *   Pon 1 = Sumberingin (pink)
 *   Pon 2 = Rejosari 1 (biru muda)
 *   Pon 3 = Rejosari 2 (orange)
 *   Pon 4 = Sumberjo
 *   Pon 5 = Tambakboyo
 *   Pon 6 = Sumber
 *   Pon 7 = Tanjung Sari
 *   Pon 8 = Gledug — seeded separately by GledugSelatanTopologySeeder, which
 *           already has full ODC/ODP/port detail, so it's skipped here.
 *
 * These areas only have the port + cable-color recap so far — no ODP/splitter
 * breakdown like Gledug's. Coordinates are placeholders; correct them via the
 * ODC map picker once real GPS points are surveyed. Re-run is safe (looked up
 * by code first).
 */
class PonPortAllocationSeeder extends Seeder
{
    public function run(): void
    {
        $olt = Olt::firstOrCreate(
            ['code' => 'OLT-001'],
            [
                'name' => 'OLT Pusat',
                'latitude' => -8.0950,
                'longitude' => 112.1600,
                'address' => 'Kantor Pusat',
                'status' => 'active',
            ],
        );

        $areas = [
            ['code' => 'ODC-SBRR', 'pon_port' => 1, 'name' => 'ODC Sumberingin', 'color' => 'Pink', 'lat' => -8.0910, 'lng' => 112.1620],
            ['code' => 'ODC-RJS1', 'pon_port' => 2, 'name' => 'ODC Rejosari 1', 'color' => 'Biru Muda', 'lat' => -8.0930, 'lng' => 112.1640],
            ['code' => 'ODC-RJS2', 'pon_port' => 3, 'name' => 'ODC Rejosari 2', 'color' => 'Orange', 'lat' => -8.0940, 'lng' => 112.1660],
            ['code' => 'ODC-SBRJ', 'pon_port' => 4, 'name' => 'ODC Sumberjo', 'color' => null, 'lat' => -8.0960, 'lng' => 112.1680],
            ['code' => 'ODC-TBY', 'pon_port' => 5, 'name' => 'ODC Tambakboyo', 'color' => null, 'lat' => -8.0980, 'lng' => 112.1700],
            ['code' => 'ODC-SBR', 'pon_port' => 6, 'name' => 'ODC Sumber', 'color' => null, 'lat' => -8.1000, 'lng' => 112.1720],
            ['code' => 'ODC-TJS', 'pon_port' => 7, 'name' => 'ODC Tanjung Sari', 'color' => null, 'lat' => -8.1020, 'lng' => 112.1740],
        ];

        foreach ($areas as $area) {
            Odc::updateOrCreate(
                ['code' => $area['code']],
                [
                    'olt_id' => $olt->id,
                    'pon_port' => $area['pon_port'],
                    'name' => $area['color'] ? "{$area['name']} ({$area['color']})" : $area['name'],
                    'latitude' => $area['lat'],
                    'longitude' => $area['lng'],
                    'capacity_ports' => 4,
                    'address' => $area['name'],
                    'status' => 'active',
                ],
            );
        }
    }
}
