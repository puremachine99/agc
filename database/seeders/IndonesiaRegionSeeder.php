<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class IndonesiaRegionSeeder extends Seeder
{
    /**
     * Columns of each region table, in the order they appear in the dump.
     *
     * @var array<string, list<string>>
     */
    private const TABLE_COLUMNS = [
        'provinces' => ['id', 'name'],
        'regencies' => ['id', 'province_id', 'name'],
        'districts' => ['id', 'regency_id', 'name'],
        'villages' => ['id', 'district_id', 'name'],
    ];

    private const CHUNK_SIZE = 1000;

    public function __construct(private readonly ?string $dumpPath = null) {}

    /**
     * Seed provinsi, kabupaten/kota, kecamatan, dan desa/kelurahan from the
     * bundled `indonesia.sql` MySQL dump. The dump's rows are parsed in PHP
     * and inserted through the query builder (its DROP/CREATE statements are
     * ignored — the schema belongs to the migration), so it also runs on
     * SQLite and doesn't trip over MySQL-only `\'` escapes. Re-running it
     * refreshes the data instead of duplicating it.
     */
    public function run(): void
    {
        $path = $this->dumpPath ?? database_path('seeders/indonesia.sql');
        $handle = fopen($path, 'r');

        if ($handle === false) {
            throw new RuntimeException("Tidak bisa membuka file wilayah: {$path}");
        }

        $this->clearRegions();

        $currentTable = null;
        $buffer = [];
        $seenIds = [];

        while (($line = fgets($handle)) !== false) {
            if (preg_match('/^INSERT INTO `(\w+)`/', $line, $match)) {
                $this->flush($currentTable, $buffer);
                $currentTable = array_key_exists($match[1], self::TABLE_COLUMNS) ? $match[1] : null;

                continue;
            }

            if ($currentTable === null || ! str_starts_with(ltrim($line), '(')) {
                continue;
            }

            $row = $this->parseRow($currentTable, $line);

            // The source dump reuses a handful of village codes for two
            // different names (e.g. 9107182005 KAMLIN/KWARI); keep the first.
            if (isset($seenIds[$currentTable][$row['id']])) {
                continue;
            }

            $seenIds[$currentTable][$row['id']] = true;
            $buffer[] = $row;

            if (count($buffer) >= self::CHUNK_SIZE) {
                $this->flush($currentTable, $buffer);
            }
        }

        $this->flush($currentTable, $buffer);
        fclose($handle);
    }

    /**
     * Turn one `('1101', '11', 'KAB. SIMEULUE'),` dump line into a row.
     *
     * @return array<string, string>
     */
    private function parseRow(string $table, string $line): array
    {
        preg_match_all("/'((?:[^'\\\\]|\\\\.)*)'/", $line, $matches);

        $columns = self::TABLE_COLUMNS[$table];
        $values = array_map('stripslashes', $matches[1]);

        if (count($values) !== count($columns)) {
            throw new RuntimeException("Baris {$table} tidak valid: ".trim($line));
        }

        return array_combine($columns, $values);
    }

    /**
     * @param  list<array<string, string>>  $buffer
     */
    private function flush(?string $table, array &$buffer): void
    {
        if ($table !== null && $buffer !== []) {
            DB::table($table)->insert($buffer);
        }

        $buffer = [];
    }

    /**
     * Child tables first, so foreign keys never block the delete.
     */
    private function clearRegions(): void
    {
        foreach (array_reverse(array_keys(self::TABLE_COLUMNS)) as $table) {
            DB::table($table)->delete();
        }
    }
}
