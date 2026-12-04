<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * The kepala's cut of a referral's clients used to be one "referral" rule
     * on the kepala's own row, the same for every referral. It now lives on
     * each referral's own row ("Untuk Kepala"), so it can differ per referral.
     *
     * Every referral gets their kepala's current rule copied onto their row,
     * so nobody's pay changes by this move; the kepala's own (now unused)
     * "referral" rule is removed. Referrals keep any value they already had
     * only when their kepala had none.
     */
    public function up(): void
    {
        $kepalaRules = DB::table('sales_commission_rules')
            ->where('type', 'referral')
            ->whereIn('sales_id', DB::table('sales')->whereNull('parent_sales_id')->select('id'))
            ->get()
            ->keyBy('sales_id');

        foreach (DB::table('sales')->whereNotNull('parent_sales_id')->get(['id', 'parent_sales_id']) as $referral) {
            $rule = $kepalaRules->get($referral->parent_sales_id);

            if (! $rule) {
                continue;
            }

            DB::table('sales_commission_rules')->updateOrInsert(
                ['sales_id' => $referral->id, 'type' => 'referral'],
                [
                    'first_join_amount' => $rule->first_join_amount,
                    'monthly_amount' => $rule->monthly_amount,
                    'monthly_from_second_payment' => $rule->monthly_from_second_payment,
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
            );
        }

        DB::table('sales_commission_rules')->whereIn('id', $kepalaRules->pluck('id'))->delete();
    }

    /**
     * Put each kepala's cut back on their own row, taken from their first
     * referral (they were all equal right after up()).
     */
    public function down(): void
    {
        $referralRules = DB::table('sales_commission_rules as r')
            ->join('sales as s', 's.id', '=', 'r.sales_id')
            ->where('r.type', 'referral')
            ->whereNotNull('s.parent_sales_id')
            ->orderBy('r.id')
            ->get(['r.*', 's.parent_sales_id']);

        foreach ($referralRules->unique('parent_sales_id') as $rule) {
            DB::table('sales_commission_rules')->updateOrInsert(
                ['sales_id' => $rule->parent_sales_id, 'type' => 'referral'],
                [
                    'first_join_amount' => $rule->first_join_amount,
                    'monthly_amount' => $rule->monthly_amount,
                    'monthly_from_second_payment' => $rule->monthly_from_second_payment,
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
            );
        }
    }
};
