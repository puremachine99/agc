<?php

use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Support\Facades\DB;

test('reference data seeder imports clients from PelangganSTBagustus.csv', function () {
    (new ReferenceDataSeeder)->run();

    // The CSV has 198 rows with both an "ID PELANGGAN" and a "NAMA PELANGGAN"
    // (later rows are blank placeholders and must be skipped).
    expect(DB::table('clients')->count())->toBe(198);

    $firstClient = DB::table('clients')->orderBy('id')->first();

    expect($firstClient->name)->toBe('RJS-H. Suyitno')
        ->and($firstClient->router_ip)->toBe('172.20.33.2')
        ->and($firstClient->address)->toBe('Rejosari (SBRR)');

    $lastClient = DB::table('clients')->orderBy('id')->get()->last();

    expect($lastClient->name)->toBe('SBRR-Sela');

    // New affiliates only present in the August CSV must be imported as sales.
    expect(DB::table('sales')->where('name', 'Dodi')->exists())->toBeTrue()
        ->and(DB::table('sales')->where('name', 'Titin')->exists())->toBeTrue();

    // The unlabeled extra address-detail column should be appended when present.
    $withNote = DB::table('clients')->where('name', 'KPK-Yogi Kuncoro')->first();

    expect($withNote->address)->toBe('Kepanjenkidul (KPK), Jl. Srigading 44');
});
