<?php

namespace Database\Seeders;

use App\Models\Client;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Imports packages and clients from the CSV files in
 * database/reference/csv/:
 *
 * - pricelist.csv: KODE PAKET, PAKET, HARGA
 * - PelangganSTBagustus.csv: has a leading blank column before "NO", so the
 *   actual data columns are shifted one to the right of the header labels:
 *   (blank), NO, ID PELANGGAN, NAMA PELANGGAN, IP, No Hp, KODE DAERAH,
 *   ALAMAT, KODE PAKET, PAKET, HARGA, TANGGAL PASANG, TANGGAL BAYAR,
 *   AFFILIATE, CATATAN ALAMAT (unlabeled extra address detail column).
 * - log_pembayaran_jun_jul.csv: ID PELANGGAN, NAMA PELANGGAN, AFFILIATE,
 *   ALAMAT, KODE PAKET, HARGA, TANGGAL BAYAR, PEMBAYARAN (CASH/BCA/BRI),
 *   KETERANGAN, TAGIHAN BELUM LUNAS. This log covers two months starting
 *   from June; each time "ID PELANGGAN" cycles back down to P0001 it marks
 *   the start of the next month's billing rows.
 *
 * Run manually against a fresh database:
 *   php artisan migrate:fresh
 *   php artisan db:seed --class=ReferenceDataSeeder
 */
class ReferenceDataSeeder extends Seeder
{
    /**
     * Sales id used for clients that have no "Affiliate" in the source data.
     */
    private int $internalSalesId;

    /**
     * @var array<int, float> Package price keyed by package id.
     */
    private array $packagePriceById = [];

    /**
     * Run the seeder.
     */
    public function run(): void
    {
        $csvDir = database_path('reference/csv');

        $packageIdByCode = $this->importPackages($this->readCsv("{$csvDir}/pricelist.csv"));

        $clientRows = $this->readCsv("{$csvDir}/PelangganSTBagustus.csv");
        $salesIdByAffiliate = $this->importSales($clientRows);
        [$clientIdByCode, $clientPackageId] = $this->importClients($clientRows, $packageIdByCode, $salesIdByAffiliate);

        $this->importPaymentLog($this->readCsv("{$csvDir}/log_pembayaran_jun_jul.csv"), $clientIdByCode, $clientPackageId);
    }

    /**
     * @return list<list<string|null>>
     */
    private function readCsv(string $path): array
    {
        $handle = fopen($path, 'r');

        if ($handle === false) {
            return [];
        }

        $rows = [];

        while (($row = fgetcsv($handle)) !== false) {
            $rows[] = array_map(fn (?string $value) => $value === '' ? null : $value, $row);
        }

        fclose($handle);

        return $rows;
    }

    /**
     * @param  list<list<string|null>>  $rows
     * @return array<string, int> package id keyed by "kode paket"
     */
    private function importPackages(array $rows): array
    {
        $packageIdByCode = [];

        foreach (array_slice($rows, 1) as $row) {
            $code = $row[0] ?? null;
            $name = $row[1] ?? null;
            $price = $row[2] ?? null;

            if (! $code || ! $name || $price === null) {
                continue;
            }

            $isDiscount = str_ends_with($code, '-Disc');

            $id = DB::table('packages')->insertGetId([
                'name' => $isDiscount ? "{$name} (Diskon)" : $name,
                'price' => $this->parsePrice($price),
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $packageIdByCode[$code] = $id;
            $this->packagePriceById[$id] = $this->parsePrice($price);
        }

        return $packageIdByCode;
    }

    private function parsePrice(string $value): float
    {
        return (float) preg_replace('/[^\d.]/', '', $value);
    }

    /**
     * @param  list<list<string|null>>  $rows
     * @return array<string, int> sales id keyed by affiliate name
     */
    private function importSales(array $rows): array
    {
        $affiliates = collect($rows)
            ->slice(1)
            ->pluck(13)
            ->filter()
            ->unique()
            ->values();

        $salesIdByAffiliate = [];
        $usedSlugs = [];

        foreach ($affiliates as $affiliate) {
            $slug = Str::slug($affiliate) ?: 'sales';
            $suffix = '';
            $attempt = 1;

            while (in_array($slug.$suffix, $usedSlugs, true)) {
                $suffix = '-'.(++$attempt);
            }

            $usedSlugs[] = $slug.$suffix;

            $user = User::factory()->create([
                'name' => $affiliate,
                'email' => "affiliate-{$slug}{$suffix}@rtrwnet.test",
                'phone' => null,
                'roles' => ['sales'],
            ]);

            $salesIdByAffiliate[$affiliate] = DB::table('sales')->insertGetId([
                'user_id' => $user->id,
                'name' => $affiliate,
                'status' => 'active',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $internalUser = User::factory()->create([
            'name' => 'Sales Internal',
            'email' => 'sales-internal@rtrwnet.test',
            'phone' => null,
            'roles' => ['sales'],
        ]);

        $this->internalSalesId = DB::table('sales')->insertGetId([
            'user_id' => $internalUser->id,
            'name' => 'Internal (tanpa affiliate)',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $salesIdByAffiliate;
    }

    /**
     * @param  list<list<string|null>>  $rows
     * @param  array<string, int>  $packageIdByCode
     * @param  array<string, int>  $salesIdByAffiliate
     * @return array{0: array<string, int>, 1: array<int, int>} [client id keyed by "ID PELANGGAN", package id keyed by client id]
     */
    private function importClients(array $rows, array $packageIdByCode, array $salesIdByAffiliate): array
    {
        $clientIdByCode = [];
        $clientPackageId = [];

        foreach (array_slice($rows, 1) as $row) {
            $externalId = $row[2] ?? null;
            $name = $row[3] ?? null;

            if (! $externalId || ! $name) {
                continue;
            }

            $packageId = $packageIdByCode[$row[8] ?? ''] ?? null;

            if (! $packageId) {
                continue;
            }

            $affiliate = $row[13] ?? null;
            $salesId = $affiliate ? ($salesIdByAffiliate[$affiliate] ?? $this->internalSalesId) : $this->internalSalesId;

            $address = trim(($row[7] ?? '').($row[6] ? " ({$row[6]})" : ''));
            $note = trim($row[14] ?? '');

            if ($note !== '') {
                $address = $address !== '' ? "{$address}, {$note}" : $note;
            }

            $client = Client::create([
                'sales_id' => $salesId,
                'package_id' => $packageId,
                'name' => $name,
                'phone' => $row[5] ?? null,
                'address' => $address ?: null,
                'router_ip' => $row[4] ?? null,
                'status' => 'active',
                'joined_at' => $this->parseInstallDate($row[11] ?? null),
            ]);

            $clientIdByCode[$externalId] = $client->id;
            $clientPackageId[$client->id] = $packageId;
        }

        return [$clientIdByCode, $clientPackageId];
    }

    private function parseInstallDate(?string $value): Carbon
    {
        if (! $value) {
            return Carbon::now();
        }

        if (ctype_digit($value)) {
            return Carbon::create(1899, 12, 30)->addDays((int) $value)->startOfDay();
        }

        $date = Carbon::createFromFormat('!j-n-y', $value);

        return $date instanceof Carbon ? $date->startOfDay() : Carbon::now();
    }

    /**
     * @param  list<list<string|null>>  $rows
     * @param  array<string, int>  $clientIdByCode
     * @param  array<int, int>  $clientPackageId
     */
    private function importPaymentLog(array $rows, array $clientIdByCode, array $clientPackageId): void
    {
        $month = 6;
        $year = 2026;
        $lastNumericId = null;
        $now = now();

        $paymentColumns = [7 => 'cash', 8 => 'transfer', 9 => 'transfer'];

        foreach (array_slice($rows, 2) as $row) {
            $externalId = $row[0] ?? null;
            $name = $row[1] ?? null;

            if (! $externalId || ! $name) {
                continue;
            }

            $numericId = (int) ltrim(substr($externalId, 1), '0');

            if ($lastNumericId !== null && $numericId < $lastNumericId) {
                $month++;

                if ($month > 12) {
                    $month = 1;
                    $year++;
                }
            }

            $lastNumericId = $numericId;

            $clientId = $clientIdByCode[$externalId] ?? null;

            if (! $clientId) {
                continue;
            }

            $packageId = $clientPackageId[$clientId] ?? null;
            $amount = $packageId ? $this->packagePriceById[$packageId] ?? 0 : 0;

            $isPaid = strtoupper((string) ($row[10] ?? '')) === 'LUNAS';
            $dueDate = Carbon::create($year, $month, 20);

            $method = 'cash';
            $paidAmount = $amount;

            foreach ($paymentColumns as $column => $columnMethod) {
                $value = $row[$column] ?? null;

                if (! is_numeric($value) || (float) $value <= 0) {
                    continue;
                }

                $method = $columnMethod;
                $paidAmount = (float) $value;
                break;
            }

            $invoiceId = DB::table('invoices')->insertGetId([
                'client_id' => $clientId,
                'period_month' => $month,
                'period_year' => $year,
                'amount' => $amount,
                'status' => $isPaid ? 'paid' : 'unpaid',
                'due_date' => $dueDate,
                'paid_at' => $isPaid ? $dueDate : null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            if (! $isPaid) {
                continue;
            }

            DB::table('payments')->insert([
                'invoice_id' => $invoiceId,
                'method' => $method,
                'amount' => $paidAmount,
                'paid_at' => $dueDate,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }
}
