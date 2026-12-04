<?php

namespace Database\Seeders;

use App\Models\DamageItem;
use Illuminate\Database\Seeder;

/**
 * The default work order options: common repairs and the extra equipment a
 * teknisi may bring. Safe to run again; existing names are left alone.
 *
 *   php artisan db:seed --class=DamageItemSeeder --force
 */
class DamageItemSeeder extends Seeder
{
    public function run(): void
    {
        $defaults = [
            ['name' => 'Ganti modem', 'category' => DamageItem::CATEGORY_REPAIR, 'requires_modem_sn' => true],
            ['name' => 'Ganti adaptor', 'category' => DamageItem::CATEGORY_REPAIR, 'requires_modem_sn' => false],
            ['name' => 'Cek kabel', 'category' => DamageItem::CATEGORY_REPAIR, 'requires_modem_sn' => false],
            ['name' => 'Router tambahan', 'category' => DamageItem::CATEGORY_EQUIPMENT, 'requires_modem_sn' => false],
            ['name' => 'Kabel LAN', 'category' => DamageItem::CATEGORY_EQUIPMENT, 'requires_modem_sn' => false],
            ['name' => 'Power bank modem', 'category' => DamageItem::CATEGORY_EQUIPMENT, 'requires_modem_sn' => false],
        ];

        foreach ($defaults as $item) {
            $exists = DamageItem::query()->whereRaw('lower(name) = ?', [strtolower($item['name'])])->exists();

            if (! $exists) {
                DamageItem::create([...$item, 'cost' => 0, 'is_active' => true]);
            }
        }
    }
}
