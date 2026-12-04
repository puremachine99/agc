<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Every role that may take payments may also ask the office to cancel one
 * it recorded by mistake; only an admin carries the cancellation out.
 */
return new class extends Migration
{
    private const PERMISSION = 'payments.request_cancellation';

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
