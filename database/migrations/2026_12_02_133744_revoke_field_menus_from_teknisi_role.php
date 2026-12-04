<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The field teknisi no longer sees Daftar Client, Topologi/jaringan or
 * Kolektor in their menu. Only the built-in teknisi role loses them; custom
 * roles (such as an office-side teknisi admin) are left as they are, and an
 * admin can grant any of these back from the role page. Any collector.*
 * permission opens the Kolektor menu, so all of them go for this role.
 */
return new class extends Migration
{
    private const REVOKED = [
        'network_clients.view', 'network_clients.update',
        'network.view', 'network.create', 'network.update', 'network.delete',
        'collector.view', 'collector.recap', 'collector.collect_cash',
    ];

    public function up(): void
    {
        $this->update(fn (array $permissions): array => array_values(array_filter(
            $permissions,
            fn (string $permission): bool => ! in_array($permission, self::REVOKED, true) && ! str_starts_with($permission, 'collector.'),
        )));
    }

    public function down(): void
    {
        $this->update(fn (array $permissions): array => array_values(array_unique([...$permissions, ...self::REVOKED])));
    }

    /**
     * @param  callable(array<int, string>): array<int, string>  $change
     */
    private function update(callable $change): void
    {
        $role = DB::table('roles')->where('slug', 'teknisi')->first(['id', 'permissions']);

        if ($role === null) {
            return;
        }

        $permissions = json_decode((string) $role->permissions, true) ?: [];

        DB::table('roles')->where('id', $role->id)->update(['permissions' => json_encode($change($permissions))]);
    }
};
