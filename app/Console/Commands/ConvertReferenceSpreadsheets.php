<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class ConvertReferenceSpreadsheets extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'reference:convert-csv';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Convert the reference .xlsx files in database/reference/ into CSV files that ReferenceDataSeeder can read quickly';

    public function handle(): int
    {
        $outputDir = database_path('reference/csv');

        if (! is_dir($outputDir)) {
            mkdir($outputDir, recursive: true);
        }

        $this->convertSheet(database_path('reference/Pelanggan STB.xlsx'), 'Setup', "{$outputDir}/setup.csv");
        $this->convertSheet(database_path('reference/Pelanggan STB.xlsx'), 'Pelanggan', "{$outputDir}/pelanggan.csv");

        foreach (['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu'] as $month) {
            $this->convertSheet(database_path('reference/Pembayaran 2026 (1).xlsx'), $month, "{$outputDir}/pembayaran-{$month}.csv");
        }

        $this->info('Done. CSV files written to '.$outputDir);

        return self::SUCCESS;
    }

    private function convertSheet(string $path, string $sheetName, string $outputPath): void
    {
        $reader = new Xlsx;
        $reader->setReadDataOnly(true);
        $reader->setLoadSheetsOnly($sheetName);

        $spreadsheet = $reader->load($path);
        $sheet = $spreadsheet->getSheetByName($sheetName);

        if (! $sheet instanceof Worksheet) {
            $this->warn("Sheet \"{$sheetName}\" not found in {$path}");

            return;
        }

        $rows = $sheet->toArray(null, true, true, false);

        $handle = fopen($outputPath, 'w');

        if ($handle === false) {
            $this->warn("Could not open {$outputPath} for writing");

            return;
        }

        foreach ($rows as $row) {
            fputcsv($handle, array_map(
                fn (mixed $value) => $value instanceof \DateTimeInterface ? $value->format('Y-m-d') : $value,
                $row,
            ));
        }

        fclose($handle);

        $this->line('Wrote '.basename($outputPath).' ('.count($rows).' rows)');
    }
}
