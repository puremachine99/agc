<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The app ran on UTC, so every timestamp it wrote is 7 hours behind the
 * WIB wall clock (a payment taken at 05:00 on 1 Dec reads 22:00 on 30 Nov).
 * The app now runs on Asia/Jakarta; this moves what was already stored onto
 * the same clock. MySQL only: other drivers (the in-memory test database)
 * start empty.
 */
return new class extends Migration
{
    private const HOURS = 7;

    public function up(): void
    {
        $this->shift(self::HOURS);
    }

    public function down(): void
    {
        $this->shift(-self::HOURS);
    }

    private function shift(int $hours): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        $columns = DB::select(
            "select TABLE_NAME as table_name, COLUMN_NAME as column_name
             from information_schema.COLUMNS
             where TABLE_SCHEMA = database() and DATA_TYPE in ('datetime', 'timestamp')"
        );

        foreach (collect($columns)->groupBy('table_name') as $table => $tableColumns) {
            $sets = $tableColumns
                ->map(fn (object $column): string => sprintf(
                    '`%1$s` = `%1$s` + interval %2$d hour',
                    $column->column_name,
                    $hours,
                ))
                ->implode(', ');

            // One statement per table so every column moves together and
            // "on update current_timestamp" columns are set explicitly.
            DB::statement("update `{$table}` set {$sets}");
        }
    }
};
