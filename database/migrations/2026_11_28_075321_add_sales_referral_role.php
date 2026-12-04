<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * A built-in role for sales who work under a kepala ("referral"), with
     * its own permission set. It starts as a copy of the Sales role's
     * current access minus "Tim Saya" (a referral can't have a team), and
     * every existing referral is moved from "sales" onto it.
     */
    public function up(): void
    {
        if (DB::table('roles')->where('slug', 'sales_referral')->exists()) {
            return;
        }

        $salesPermissions = json_decode((string) DB::table('roles')->where('slug', 'sales')->value('permissions'), true) ?: [];
        $permissions = array_values(array_filter(
            $salesPermissions,
            fn (string $permission): bool => ! str_starts_with($permission, 'my_team.'),
        ));

        DB::table('roles')->insert([
            'slug' => 'sales_referral',
            'name' => 'Sales Referral',
            'description' => 'Sales yang berada di bawah kepala. Diberikan otomatis begitu sales punya kepala; user dengan role ini otomatis punya profil sales.',
            'permissions' => json_encode($permissions),
            'is_system' => true,
            'is_super_admin' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->swapRole(referrals: true, from: 'sales', to: 'sales_referral');
    }

    public function down(): void
    {
        $this->swapRole(referrals: true, from: 'sales_referral', to: 'sales');

        DB::table('roles')->where('slug', 'sales_referral')->delete();
    }

    private function swapRole(bool $referrals, string $from, string $to): void
    {
        $userIds = DB::table('sales')
            ->when($referrals, fn ($query) => $query->whereNotNull('parent_sales_id'))
            ->whereNotNull('user_id')
            ->pluck('user_id');

        foreach (DB::table('users')->whereIn('id', $userIds)->get(['id', 'roles']) as $user) {
            $roles = json_decode((string) $user->roles, true) ?: [];

            if (! in_array($from, $roles, true)) {
                continue;
            }

            $roles = array_values(array_unique(array_map(fn (string $role): string => $role === $from ? $to : $role, $roles)));

            DB::table('users')->where('id', $user->id)->update(['roles' => json_encode($roles)]);
        }
    }
};
