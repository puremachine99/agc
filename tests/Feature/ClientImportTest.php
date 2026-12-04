<?php

use App\Models\Client;
use App\Models\Odp;
use App\Models\OdpPort;
use App\Models\Package;
use App\Models\User;
use App\Services\ClientImportService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->admin = User::factory()->create(['roles' => ['admin']]);

    $this->salesId = DB::table('sales')->insertGetId([
        'user_id' => User::factory()->create(['roles' => ['sales']])->id,
        'name' => 'Andi',
        'status' => 'active',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->packageId = DB::table('packages')->insertGetId([
        'name' => 'Paket 20 Mbps',
        'price' => 150000,
        'is_active' => true,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
});

/**
 * @param  list<list<string>>  $rows
 */
function clientCsv(array $rows, string $delimiter = ','): UploadedFile
{
    $lines = [implode($delimiter, array_column(ClientImportService::COLUMNS, 'header'))];

    foreach ($rows as $row) {
        $lines[] = implode($delimiter, $row);
    }

    return UploadedFile::fake()->createWithContent('clients.csv', implode("\n", $lines));
}

/**
 * Build a CSV row in template column order.
 *
 * @param  array<string, string>  $overrides
 * @return list<string>
 */
function clientCsvRow(array $overrides = []): array
{
    $row = array_fill_keys(array_keys(ClientImportService::COLUMNS), '');

    return array_values(array_merge($row, [
        'nama' => 'Budi Santoso',
        'telepon' => '081234567890',
        'paket' => 'Paket 20 Mbps',
        'sales' => 'Andi',
        'tanggal_pasang' => '2026-11-01',
    ], $overrides));
}

test('admin can download the sample csv with formatted headers', function () {
    $response = $this->actingAs($this->admin)->get(route('clients.import.template'));

    $response->assertOk()->assertDownload('contoh-import-client.csv');

    $lines = preg_split('/\R/', trim(str_replace("\xEF\xBB\xBF", '', $response->streamedContent())));
    $headers = str_getcsv($lines[0], escape: '');
    $example = array_combine($headers, str_getcsv($lines[1], escape: ''));

    expect($headers)->toContain('nama*', 'paket (nama paket)', 'tanggal_pasang* (YYYY-MM-DD)')
        ->and($headers)->not->toContain('jatuh_tempo (1-28)')
        ->and($example['sales* (nama sales)'])->toBe('Andi')
        ->and($example['paket (nama paket)'])->toBe('Paket 20 Mbps');
});

test('the sample csv can be imported back as is', function () {
    $template = $this->actingAs($this->admin)->get(route('clients.import.template'))->streamedContent();

    $this->post(route('clients.import.store'), [
        'file' => UploadedFile::fake()->createWithContent('contoh.csv', $template),
    ])->assertRedirect(route('clients.index'))->assertSessionHasNoErrors();

    expect(Client::count())->toBe(1);
});

test('admin can import clients from csv', function () {
    $this->actingAs($this->admin)
        ->post(route('clients.import.store'), [
            'file' => clientCsv([
                clientCsvRow(['tanggal_pasang' => '2026-11-05', 'status' => 'pending_installation', 'latitude' => '-8.0954']),
                clientCsvRow(['nama' => 'Siti', 'telepon' => '81299998888', 'tanggal_pasang' => '15/10/2026']),
            ]),
        ])
        ->assertRedirect(route('clients.index'))
        ->assertSessionHasNoErrors();

    $budi = Client::where('name', 'Budi Santoso')->firstOrFail();
    $siti = Client::where('name', 'Siti')->firstOrFail();

    expect($budi->sales_id)->toBe($this->salesId)
        ->and($budi->package_id)->toBe($this->packageId)
        ->and($budi->status)->toBe('pending_installation')
        ->and($budi->billing_due_day)->toBe(5)
        ->and($budi->latitude)->toBe(-8.0954)
        ->and($siti->status)->toBe('active')
        ->and($siti->billing_due_day)->toBe(15)
        ->and($siti->phone)->toBe('081299998888')
        ->and($siti->joined_at->toDateString())->toBe('2026-10-15');
});

test('semicolon separated csv is accepted', function () {
    $this->actingAs($this->admin)
        ->post(route('clients.import.store'), ['file' => clientCsv([clientCsvRow()], ';')])
        ->assertSessionHasNoErrors();

    expect(Client::count())->toBe(1);
});

test('nothing is imported when any row is invalid', function () {
    $this->actingAs($this->admin)
        ->post(route('clients.import.store'), [
            'file' => clientCsv([
                clientCsvRow(),
                clientCsvRow(['nama' => 'Siti', 'telepon' => '', 'paket' => 'Paket Tidak Ada']),
                clientCsvRow(['nama' => 'Joko', 'telepon' => '', 'sales' => 'Tidak Ada', 'tanggal_pasang' => '2026-13-45']),
            ]),
        ])
        ->assertSessionHasErrors(['rows.3', 'rows.4'])
        ->assertSessionDoesntHaveErrors(['rows.2']);

    expect(Client::count())->toBe(0);

    $errors = session('errors')->getBag('default');

    expect($errors->first('rows.3'))->toContain('Baris 3', 'Paket "Paket Tidak Ada" tidak ditemukan')
        ->and($errors->first('rows.4'))->toContain('Sales "Tidak Ada" tidak ditemukan', 'YYYY-MM-DD');
});

test('duplicate clients are rejected', function () {
    $this->actingAs($this->admin)
        ->post(route('clients.import.store'), ['file' => clientCsv([clientCsvRow(), clientCsvRow()])])
        ->assertSessionHasErrors(['rows.3']);

    expect(session('errors')->first('rows.3'))->toContain('dobel dengan baris 2');

    $this->post(route('clients.import.store'), ['file' => clientCsv([clientCsvRow()])])->assertSessionHasNoErrors();
    $this->post(route('clients.import.store'), ['file' => clientCsv([clientCsvRow()])])->assertSessionHasErrors(['rows.2']);

    expect(Client::count())->toBe(1);
});

test('package must be on the sales pricelist', function () {
    $otherSalesId = DB::table('sales')->insertGetId([
        'user_id' => User::factory()->create(['roles' => ['sales']])->id,
        'name' => 'Budi Sales',
        'status' => 'active',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    Package::findOrFail($this->packageId)->sales()->attach($otherSalesId);

    $this->actingAs($this->admin)
        ->post(route('clients.import.store'), ['file' => clientCsv([clientCsvRow()])])
        ->assertSessionHasErrors(['rows.2']);

    expect(session('errors')->first('rows.2'))->toContain('bukan bagian dari pricelist');
});

test('clients can be attached to odp ports and clashing ports are rejected', function () {
    $odp = Odp::factory()->create(['code' => 'ODP-GLD-01', 'capacity_ports' => 8]);

    $this->actingAs($this->admin)
        ->post(route('clients.import.store'), [
            'file' => clientCsv([
                clientCsvRow(['kode_odp' => 'ODP-GLD-01', 'port_odp' => '3']),
                clientCsvRow(['nama' => 'Siti', 'telepon' => '', 'kode_odp' => 'ODP-GLD-01', 'port_odp' => '3']),
                clientCsvRow(['nama' => 'Joko', 'telepon' => '', 'kode_odp' => 'ODP-GLD-01', 'port_odp' => '9']),
                clientCsvRow(['nama' => 'Ani', 'telepon' => '', 'kode_odp' => 'ODP-GLD-01']),
            ]),
        ])
        ->assertSessionHasErrors(['rows.3', 'rows.4', 'rows.5']);

    expect(session('errors')->first('rows.3'))->toContain('sudah dipakai')
        ->and(session('errors')->first('rows.4'))->toContain('melebihi kapasitas')
        ->and(session('errors')->first('rows.5'))->toContain('port_odp wajib diisi');

    $this->post(route('clients.import.store'), [
        'file' => clientCsv([clientCsvRow(['kode_odp' => 'odp-gld-01', 'port_odp' => '3'])]),
    ])->assertSessionHasNoErrors();

    $client = Client::firstOrFail();
    $port = OdpPort::where('client_id', $client->id)->firstOrFail();

    expect($client->odp_id)->toBe($odp->id)
        ->and($port->odp_id)->toBe($odp->id)
        ->and($port->port_number)->toBe(3);
});

test('file missing required columns is rejected', function () {
    $this->actingAs($this->admin)
        ->post(route('clients.import.store'), [
            'file' => UploadedFile::fake()->createWithContent('clients.csv', "nama,telepon\nBudi,0812"),
        ])
        ->assertSessionHasErrors(['file']);

    expect(session('errors')->first('file'))->toContain('sales', 'tanggal_pasang')
        ->not->toContain('paket');
});

test('non admin users cannot import clients', function () {
    $this->actingAs(User::factory()->create(['roles' => ['teknisi']]))
        ->post(route('clients.import.store'), ['file' => clientCsv([clientCsvRow()])])
        ->assertForbidden();

    expect(Client::count())->toBe(0);
});

test('clients can be imported without a package', function () {
    $this->actingAs($this->admin)
        ->post(route('clients.import.store'), ['file' => clientCsv([clientCsvRow(['paket' => ''])])])
        ->assertSessionHasNoErrors();

    expect(Client::sole()->package_id)->toBeNull();
});

test('the sample csv leaves the package empty when no package exists yet', function () {
    Package::query()->delete();

    $template = $this->actingAs($this->admin)->get(route('clients.import.template'))->streamedContent();

    $this->post(route('clients.import.store'), [
        'file' => UploadedFile::fake()->createWithContent('contoh.csv', $template),
    ])->assertSessionHasNoErrors();

    expect(Client::sole()->package_id)->toBeNull();
});
