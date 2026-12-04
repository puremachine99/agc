<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Every role that may take payments may also hand the money over (setor)
 * with a proof of transfer, so nobody loses access when the feature lands.
 */
return new class extends Migration
{
    private const PERMISSION = 'collector.submit_deposits';

    public function up(): void
    {
        foreach (DB::table('roles')->get(['id', 'permissions']) as $role) {
            $permissions = json_decode((string) $role->permissions, true) ?: [];

            if (! in_array('collector.collect_cash', $permissions, true) || in_array(self::PERMISSION, $permissions, true)) {
                continue;
            }

            $permissions[] = self::PERMISSION;

            DB::table('roles')->where('id', $role->id)->update(['permissions' => json_encode(array_values($permissions))]);
        }
    }

    public function down(): void
    {
        foreach (DB::table('roles')->get(['id', 'permissions']) as $role) {
            $permissions = json_decode((string) $role->permissions, true) ?: [];

            DB::table('roles')->where('id', $role->id)->update([
                'permissions' => json_encode(array_values(array_diff($permissions, [self::PERMISSION]))),
            ]);
        }
    }
};
