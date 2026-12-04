<?php

namespace App\Services;

use App\Models\Client;
use App\Models\Odp;
use App\Models\OdpPort;
use App\Models\Package;
use App\Models\Sales;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Collection as BaseCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

/**
 * Imports clients from a CSV file. The whole file is validated first; if any
 * row is invalid nothing is saved, so a fixed file can simply be re-uploaded.
 */
class ClientImportService
{
    public const MAX_ROWS = 1000;

    /**
     * CSV columns, in template order. The header text may carry a "*" (required)
     * and a "(format hint)"; both are ignored when matching headers.
     *
     * @var array<string, array{header: string, required: bool, description: string, example: string}>
     */
    public const COLUMNS = [
        'nama' => ['header' => 'nama*', 'required' => true, 'description' => 'Nama client', 'example' => 'Budi Santoso'],
        'telepon' => ['header' => 'telepon (08xxxxxxxxxx)', 'required' => false, 'description' => 'Nomor HP/WA, angka saja', 'example' => '081234567890'],
        'paket' => ['header' => 'paket (nama paket)', 'required' => false, 'description' => 'Nama paket persis seperti di menu Pricelist. Boleh kosong; client tanpa paket tidak ditagih sampai paketnya diisi', 'example' => 'Paket 20 Mbps'],
        'sales' => ['header' => 'sales* (nama sales)', 'required' => true, 'description' => 'Nama sales aktif persis seperti di menu Sales', 'example' => 'Sales Utama'],
        'status' => ['header' => 'status (active/pending_installation/inactive/suspended)', 'required' => false, 'description' => 'Kosong = active', 'example' => 'active'],
        'tanggal_pasang' => ['header' => 'tanggal_pasang* (YYYY-MM-DD)', 'required' => true, 'description' => 'Tanggal pemasangan, boleh juga DD/MM/YYYY. Tagihan jatuh tempo tiap bulan di tanggal ini, mulai bulan berikutnya', 'example' => '2026-11-01'],
        'router_ip' => ['header' => 'router_ip (contoh 10.0.0.2)', 'required' => false, 'description' => 'IP router client', 'example' => '10.0.0.2'],
        'modem_sn' => ['header' => 'modem_sn', 'required' => false, 'description' => 'Serial number modem', 'example' => 'ZTEGC1234567'],
        'alamat' => ['header' => 'alamat', 'required' => false, 'description' => 'Alamat lengkap', 'example' => 'Jl. Melati No. 5 RT 01 RW 02'],
        'desa' => ['header' => 'desa', 'required' => false, 'description' => 'Desa/kelurahan', 'example' => 'Gledug'],
        'kecamatan' => ['header' => 'kecamatan', 'required' => false, 'description' => 'Kecamatan', 'example' => 'Sanankulon'],
        'kota' => ['header' => 'kota', 'required' => false, 'description' => 'Kabupaten/kota', 'example' => 'Kabupaten Blitar'],
        'provinsi' => ['header' => 'provinsi', 'required' => false, 'description' => 'Provinsi', 'example' => 'Jawa Timur'],
        'latitude' => ['header' => 'latitude (contoh -8.0954)', 'required' => false, 'description' => 'Koordinat lintang, titik sebagai desimal', 'example' => '-8.0954'],
        'longitude' => ['header' => 'longitude (contoh 112.1609)', 'required' => false, 'description' => 'Koordinat bujur, titik sebagai desimal', 'example' => '112.1609'],
        'kode_odp' => ['header' => 'kode_odp', 'required' => false, 'description' => 'Kode ODP, kosongkan jika belum ditentukan', 'example' => ''],
        'port_odp' => ['header' => 'port_odp (angka)', 'required' => false, 'description' => 'Nomor port di ODP, wajib jika kode_odp diisi', 'example' => ''],
    ];

    public function __construct(private readonly ClientOdpPortService $odpPorts) {}

    /**
     * Build the downloadable sample CSV: the header row plus one example row
     * that uses real package/sales names when available.
     */
    public function templateCsv(): string
    {
        $example = array_map(fn (array $column): string => $column['example'], self::COLUMNS);

        $sales = Sales::query()->where('status', 'active')->orderBy('name')->first();
        $package = Package::query()
            ->with('sales:id')
            ->where('is_active', true)
            ->orderBy('name')
            ->get()
            ->first(fn (Package $package): bool => $package->isAvailableTo($sales));

        if ($sales) {
            $example['sales'] = $sales->name;
            // Leave the package empty when there is none yet, so the sample
            // still imports as is.
            $example['paket'] = $package->name ?? '';
        }

        $handle = $this->openTempStream();
        fwrite($handle, "\xEF\xBB\xBF");
        fputcsv($handle, array_column(self::COLUMNS, 'header'), escape: '');
        fputcsv($handle, array_values($example), escape: '');
        rewind($handle);
        $csv = stream_get_contents($handle);
        fclose($handle);

        return $csv;
    }

    /**
     * Validate and import every row of the CSV file.
     *
     * @return int The number of imported clients.
     *
     * @throws ValidationException
     */
    public function import(string $path): int
    {
        $rows = $this->readRows($path);
        $lookups = $this->loadLookups();

        $prepared = [];
        $errors = [];
        $claimedPorts = [];
        $seenClients = [];

        foreach ($rows as $lineNumber => $row) {
            $rowErrors = [];
            $data = $this->prepareRow($row, $lookups, $rowErrors);

            if ($data !== null && $rowErrors === []) {
                $this->checkConflicts($lineNumber, $data, $row, $lookups, $claimedPorts, $seenClients, $rowErrors);
            }

            if ($rowErrors !== []) {
                $errors["rows.{$lineNumber}"] = "Baris {$lineNumber}: ".implode(' ', $rowErrors);

                continue;
            }

            $prepared[] = $data;
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        DB::transaction(function () use ($prepared): void {
            foreach ($prepared as $data) {
                $client = Client::create(collect($data)->except(['port_number'])->all());

                $this->odpPorts->sync($client, $data['odp_id'], $data['port_number'], null);
            }
        });

        return count($prepared);
    }

    /**
     * Read the CSV into rows keyed by their row number in the spreadsheet
     * (the header is row 1), each row keyed by column name. Accepts comma or
     * semicolon delimiters and quoted values spanning several lines.
     *
     * @return array<int, array<string, string>>
     *
     * @throws ValidationException
     */
    private function readRows(string $path): array
    {
        $content = (string) preg_replace('/^\xEF\xBB\xBF/', '', (string) file_get_contents($path));
        $content = (string) preg_replace('/^sep=.\R/i', '', $content);
        $firstLine = strtok($content, "\r\n");

        if ($firstLine === false || trim($firstLine) === '') {
            throw ValidationException::withMessages(['file' => 'File CSV kosong.']);
        }

        $delimiter = substr_count($firstLine, ';') > substr_count($firstLine, ',') ? ';' : ',';

        $handle = $this->openTempStream();
        fwrite($handle, $content);
        rewind($handle);

        $headers = array_map(
            fn (?string $header): string => $this->normalizeHeader((string) $header),
            fgetcsv($handle, separator: $delimiter, escape: '') ?: [],
        );

        $missing = array_diff(
            array_keys(array_filter(self::COLUMNS, fn (array $column): bool => $column['required'])),
            $headers,
        );

        if ($missing !== []) {
            fclose($handle);

            throw ValidationException::withMessages([
                'file' => 'Kolom wajib tidak ditemukan: '.implode(', ', $missing).'. Gunakan file contoh sebagai template.',
            ]);
        }

        $rows = [];
        $rowNumber = 1;

        while (($values = fgetcsv($handle, separator: $delimiter, escape: '')) !== false) {
            $rowNumber++;

            if (array_filter($values, fn (?string $value): bool => trim((string) $value) !== '') === []) {
                continue;
            }

            if (count($rows) >= self::MAX_ROWS) {
                fclose($handle);

                throw ValidationException::withMessages(['file' => 'Maksimal '.self::MAX_ROWS.' client per file.']);
            }

            $row = [];

            foreach ($headers as $position => $header) {
                if (array_key_exists($header, self::COLUMNS)) {
                    $row[$header] = trim((string) ($values[$position] ?? ''));
                }
            }

            $rows[$rowNumber] = $row;
        }

        fclose($handle);

        if ($rows === []) {
            throw ValidationException::withMessages(['file' => 'File CSV tidak berisi data client.']);
        }

        return $rows;
    }

    private function normalizeHeader(string $header): string
    {
        $header = preg_replace('/\(.*?\)/', '', strtolower($header));
        $header = str_replace('*', '', (string) $header);

        return (string) preg_replace('/[\s-]+/', '_', trim($header));
    }

    /**
     * @return array{sales: Collection<string, Sales>, packages: BaseCollection<array-key, Collection<int, Package>>, odps: Collection<string, Odp>}
     */
    private function loadLookups(): array
    {
        return [
            'sales' => Sales::query()->where('status', 'active')->get()->keyBy(fn (Sales $sales): string => mb_strtolower($sales->name)),
            'packages' => Package::query()->with('sales:id')->where('is_active', true)->get()->groupBy(fn (Package $package): string => mb_strtolower($package->name))->toBase(),
            'odps' => Odp::query()->withCount('clients')->get()->keyBy(fn (Odp $odp): string => mb_strtolower($odp->code)),
        ];
    }

    /**
     * Turn a raw CSV row into client attributes, collecting any problems.
     *
     * @param  array<string, string>  $row
     * @param  array{sales: Collection<string, Sales>, packages: BaseCollection<array-key, Collection<int, Package>>, odps: Collection<string, Odp>}  $lookups
     * @param  list<string>  $errors
     * @return array<string, mixed>|null
     */
    private function prepareRow(array $row, array $lookups, array &$errors): ?array
    {
        $value = fn (string $key): ?string => ($row[$key] ?? '') === '' ? null : $row[$key];

        $validator = Validator::make([
            'nama' => $value('nama'),
            'telepon' => $this->normalizePhone($value('telepon')),
            'status' => $value('status') ? strtolower($value('status')) : null,
            'tanggal_pasang' => $this->normalizeDate($value('tanggal_pasang')),
            'latitude' => $value('latitude') ? str_replace(',', '.', $value('latitude')) : null,
            'longitude' => $value('longitude') ? str_replace(',', '.', $value('longitude')) : null,
            'port_odp' => $value('port_odp'),
            'router_ip' => $value('router_ip'),
            'modem_sn' => $value('modem_sn'),
            'desa' => $value('desa'),
            'kecamatan' => $value('kecamatan'),
            'kota' => $value('kota'),
            'provinsi' => $value('provinsi'),
        ], [
            'nama' => ['required', 'string', 'max:255'],
            'telepon' => ['nullable', 'string', 'max:20'],
            'status' => ['nullable', Rule::in(['pending_installation', 'active', 'inactive', 'suspended'])],
            'tanggal_pasang' => ['required', 'date_format:Y-m-d'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'port_odp' => ['nullable', 'integer', 'min:1'],
            'router_ip' => ['nullable', 'string', 'max:255'],
            'modem_sn' => ['nullable', 'string', 'max:255'],
            'desa' => ['nullable', 'string', 'max:255'],
            'kecamatan' => ['nullable', 'string', 'max:255'],
            'kota' => ['nullable', 'string', 'max:255'],
            'provinsi' => ['nullable', 'string', 'max:255'],
        ], [
            'tanggal_pasang.date_format' => 'Kolom tanggal_pasang harus berformat YYYY-MM-DD.',
        ]);

        foreach ($validator->errors()->all() as $message) {
            $errors[] = $message;
        }

        $sales = $value('sales') ? $lookups['sales']->get(mb_strtolower($value('sales'))) : null;

        if (! $value('sales')) {
            $errors[] = 'Kolom sales wajib diisi.';
        } elseif (! $sales) {
            $errors[] = "Sales \"{$value('sales')}\" tidak ditemukan atau tidak aktif.";
        }

        $package = null;

        if ($value('paket')) {
            $candidates = $lookups['packages']->get(mb_strtolower($value('paket')), collect());
            $package = $candidates->first(fn (Package $package): bool => $package->isAvailableTo($sales));

            if ($candidates->isEmpty()) {
                $errors[] = "Paket \"{$value('paket')}\" tidak ditemukan atau tidak aktif.";
            } elseif ($sales && ! $package) {
                $errors[] = "Paket \"{$value('paket')}\" bukan bagian dari pricelist sales {$sales->name}.";
            }
        }

        $odp = null;

        if ($value('kode_odp')) {
            $odp = $lookups['odps']->get(mb_strtolower($value('kode_odp')));

            if (! $odp) {
                $errors[] = "ODP dengan kode \"{$value('kode_odp')}\" tidak ditemukan.";
            } elseif (! $value('port_odp')) {
                $errors[] = 'Kolom port_odp wajib diisi jika kode_odp diisi.';
            }
        } elseif ($value('port_odp')) {
            $errors[] = 'Kolom kode_odp wajib diisi jika port_odp diisi.';
        }

        if ($errors !== []) {
            return null;
        }

        $validated = $validator->validated();

        return [
            'sales_id' => $sales->id,
            'package_id' => $package?->id,
            'odp_id' => $odp?->id,
            'port_number' => $odp ? (int) $validated['port_odp'] : null,
            'name' => $validated['nama'],
            'phone' => $validated['telepon'],
            'address' => $value('alamat'),
            'village' => $validated['desa'],
            'district' => $validated['kecamatan'],
            'city' => $validated['kota'],
            'province' => $validated['provinsi'],
            'latitude' => $validated['latitude'],
            'longitude' => $validated['longitude'],
            'router_ip' => $validated['router_ip'],
            'modem_sn' => $validated['modem_sn'],
            'status' => $validated['status'] ?? Client::STATUS_ACTIVE,
            'joined_at' => $validated['tanggal_pasang'],
        ];
    }

    /**
     * Reject duplicate clients and ODP port clashes, both against the database
     * and against earlier rows of the same file.
     *
     * @param  array<string, mixed>  $data
     * @param  array<string, string>  $row
     * @param  array{sales: Collection<string, Sales>, packages: BaseCollection<array-key, Collection<int, Package>>, odps: Collection<string, Odp>}  $lookups
     * @param  array<int, list<int>>  $claimedPorts
     * @param  array<string, int>  $seenClients
     * @param  list<string>  $errors
     */
    private function checkConflicts(int $lineNumber, array $data, array $row, array $lookups, array &$claimedPorts, array &$seenClients, array &$errors): void
    {
        if ($data['phone'] !== null) {
            $clientKey = mb_strtolower($data['name']).'|'.$data['phone'];

            if (isset($seenClients[$clientKey])) {
                $errors[] = "Client {$data['name']} ({$data['phone']}) dobel dengan baris {$seenClients[$clientKey]}.";
            } elseif (Client::where('name', $data['name'])->where('phone', $data['phone'])->exists()) {
                $errors[] = "Client {$data['name']} ({$data['phone']}) sudah terdaftar.";
            }

            $seenClients[$clientKey] ??= $lineNumber;
        }

        if ($data['odp_id'] === null) {
            return;
        }

        $odp = $lookups['odps']->get(mb_strtolower($row['kode_odp']));
        $portNumber = (int) $data['port_number'];
        $claimed = $claimedPorts[$odp->id] ?? [];

        if ($portNumber > $odp->capacity_ports) {
            $errors[] = "Port {$portNumber} melebihi kapasitas ODP {$odp->code} ({$odp->capacity_ports} port).";
        } elseif (in_array($portNumber, $claimed, true) || OdpPort::where('odp_id', $odp->id)->where('port_number', $portNumber)->exists()) {
            $errors[] = "Port {$portNumber} di ODP {$odp->code} sudah dipakai.";
        } elseif ($odp->clients_count + count($claimed) >= $odp->capacity_ports) {
            $errors[] = "ODP {$odp->code} sudah penuh.";
        }

        if ($errors === []) {
            $claimedPorts[$odp->id][] = $portNumber;
        }
    }

    /**
     * @return resource
     */
    private function openTempStream()
    {
        $handle = fopen('php://temp', 'r+');

        if ($handle === false) {
            throw new RuntimeException('Tidak dapat membuat stream sementara untuk CSV.');
        }

        return $handle;
    }

    private function normalizePhone(?string $phone): ?string
    {
        if ($phone === null) {
            return null;
        }

        $digits = preg_replace('/[^\d+]/', '', $phone);

        return str_starts_with((string) $digits, '8') ? '0'.$digits : $digits;
    }

    private function normalizeDate(?string $date): ?string
    {
        if ($date === null) {
            return null;
        }

        foreach (['Y-m-d', 'd/m/Y', 'd-m-Y'] as $format) {
            try {
                $parsed = Carbon::createFromFormat($format, $date);
            } catch (Throwable) {
                continue;
            }

            if ($parsed && $parsed->format($format) === $date) {
                return $parsed->format('Y-m-d');
            }
        }

        return $date;
    }
}
