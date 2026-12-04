<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * "Ajukan pembatalan" first lived in the Pembayaran module, where any of its
 * permissions also opens the Billing → Pembayaran page. It belongs to
 * Penagihan (it is used on Setoran), so collectors don't see every payment.
 */
return new class extends Migration
{
    private const OLD = 'payments.request_cancellation';

    private const NEW = 'collector.request_cancellation';

    public function up(): void
    {
        $this->rename(self::OLD, self::NEW);
    }

    public function down(): void
    {
        $this->rename(self::NEW, self::OLD);
    }

    private function rename(string $from, string $to): void
    {
        foreach (DB::table('roles')->get(['id', 'permissions']) as $role) {
            $permissions = json_decode((string) $role->permissions, true) ?: [];

            if (! in_array($from, $permissions, true)) {
                continue;
            }

            $permissions = array_values(array_unique(array_map(
                fn (string $permission): string => $permission === $from ? $to : $permission,
                $permissions,
            )));

            DB::table('roles')->where('id', $role->id)->update(['permissions' => json_encode($permissions)]);
        }
    }
};
