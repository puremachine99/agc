<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed a clean database: only the main accounts and the Indonesian region
     * master data. Operational data (packages, network topology, sales, clients,
     * invoices, payments) starts empty.
     */
    public function run(): void
    {
        $this->call(MainAccountSeeder::class);
        $this->call(IndonesiaRegionSeeder::class);
    }
}
