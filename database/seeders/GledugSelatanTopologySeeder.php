<?php

namespace Database\Seeders;

use App\Models\Odc;
use App\Models\Odp;
use App\Models\OdpPort;
use App\Models\Olt;
use Illuminate\Database\Seeder;

/**
 * Seeds the real PON splitter chain reported for Ds. Gledug Selatan:
 *
 *   OLT PON 8 → (1:2 @ +5dB) → ODC A (1:4 local) / ODC B (1:4)
 *   (Gledug started on a "cadangan" reserve slot and was promoted to Pon 8
 *   per the 18 April 2026 PSB recap — see PonPortAllocationSeeder.)
 *   ODC A → ODP A (1:8 @ -8dB), ODP B (1:8 @ -8dB), ODP C (20:80 tap @ -8dB)
 *   ODP C → 20% leg: local 1:8 @ -14dB (its own client ports)
 *          80% leg: continues to ODP D (1:2 @ -18dB)
 *   ODP D → local 1:4 (its own client ports) / continues to ODP E (1:4 @ -18dB)
 *
 * Coordinates are placeholders near the existing seeded network — correct them
 * via the ODC/ODP map picker once real GPS points are surveyed.
 *
 * Port occupants are stored as free-text labels (not linked to a Client record)
 * since the names given ("mamat", "wulan", "mushola", "kosong", ...) couldn't be
 * safely matched to a specific existing customer without risking a wrong link.
 * Re-run is safe: everything is looked up by code first.
 */
class GledugSelatanTopologySeeder extends Seeder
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

        $odcA = Odc::updateOrCreate(
            ['code' => 'ODC-GLG-A'],
            [
                'olt_id' => $olt->id,
                'pon_port' => 8,
                'name' => 'ODC Gledug A',
                'latitude' => -8.0870,
                'longitude' => 112.1450,
                'capacity_ports' => 4,
                'splitter_ratio' => '1:2 @ +5dB → 1:4 (lokal)',
                'input_db' => 5.00,
                'address' => 'Ds. Gledug Selatan',
                'status' => 'active',
            ],
        );

        Odc::updateOrCreate(
            ['code' => 'ODC-GLG-B'],
            [
                'olt_id' => $olt->id,
                'pon_port' => 8,
                'name' => 'ODC Gledug B',
                'latitude' => -8.0880,
                'longitude' => 112.1470,
                'capacity_ports' => 4,
                'splitter_ratio' => '1:2 @ +5dB → 1:4',
                'input_db' => 5.00,
                'address' => 'Ds. Gledug Selatan',
                'status' => 'active',
            ],
        );

        $odpA = Odp::updateOrCreate(
            ['code' => 'ODP-GLG-A'],
            [
                'odc_id' => $odcA->id,
                'parent_odp_id' => null,
                'name' => 'ODP Gledug A',
                'latitude' => -8.0865,
                'longitude' => 112.1440,
                'capacity_ports' => 8,
                'splitter_ratio' => '1:8',
                'input_db' => -8.00,
                'address' => 'Ds. Gledug Selatan',
                'status' => 'active',
            ],
        );

        $odpB = Odp::updateOrCreate(
            ['code' => 'ODP-GLG-B'],
            [
                'odc_id' => $odcA->id,
                'parent_odp_id' => null,
                'name' => 'ODP Gledug B',
                'latitude' => -8.0860,
                'longitude' => 112.1435,
                'capacity_ports' => 8,
                'splitter_ratio' => '1:8',
                'input_db' => -8.00,
                'address' => 'Ds. Gledug Selatan',
                'status' => 'active',
            ],
        );

        $odpC = Odp::updateOrCreate(
            ['code' => 'ODP-GLG-C'],
            [
                'odc_id' => $odcA->id,
                'parent_odp_id' => null,
                'name' => 'ODP Gledug C',
                'latitude' => -8.0855,
                'longitude' => 112.1430,
                'capacity_ports' => 8,
                'splitter_ratio' => '20:80 tap → 1:8 (lokal)',
                'input_db' => -14.00,
                'address' => 'Ds. Gledug Selatan',
                'status' => 'active',
            ],
        );

        $odpD = Odp::updateOrCreate(
            ['code' => 'ODP-GLG-D'],
            [
                'odc_id' => $odcA->id,
                'parent_odp_id' => $odpC->id,
                'name' => 'ODP Gledug D',
                'latitude' => -8.0850,
                'longitude' => 112.1425,
                'capacity_ports' => 4,
                'splitter_ratio' => '1:2 → 1:4 (lokal)',
                'input_db' => -18.00,
                'address' => 'Ds. Gledug Selatan (lanjutan tap 80% ODP C)',
                'status' => 'active',
            ],
        );

        Odp::updateOrCreate(
            ['code' => 'ODP-GLG-E'],
            [
                'odc_id' => $odcA->id,
                'parent_odp_id' => $odpD->id,
                'name' => 'ODP Gledug E',
                'latitude' => -8.0845,
                'longitude' => 112.1420,
                'capacity_ports' => 4,
                'splitter_ratio' => '1:4',
                'input_db' => -18.00,
                'address' => 'Ds. Gledug Selatan (lanjutan splitter ODP D)',
                'status' => 'active',
            ],
        );

        $this->seedPorts($odpA, [
            1 => 'Pak Mahfud',
            2 => 'Denis',
        ]);

        $this->seedPorts($odpB, [
            1 => 'Rumah',
            2 => 'Rumah Depan',
            3 => 'Fadil',
            4 => 'Faujan',
            5 => 'Farhan',
            6 => 'Mushola',
            7 => 'Mamat',
            8 => 'Kosong',
        ]);

        $this->seedPorts($odpC, [
            1 => 'Syifa',
        ]);

        $this->seedPorts($odpD, [
            1 => 'Wulan',
            2 => 'KDMP Sumberingin',
        ]);
    }

    /**
     * @param  array<int, string>  $labelsByPort
     */
    private function seedPorts(Odp $odp, array $labelsByPort): void
    {
        for ($port = 1; $port <= $odp->capacity_ports; $port++) {
            OdpPort::updateOrCreate(
                ['odp_id' => $odp->id, 'port_number' => $port],
                ['label' => $labelsByPort[$port] ?? 'Kosong'],
            );
        }
    }
}
