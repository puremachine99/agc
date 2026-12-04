<?php

namespace App\Http\Requests;

use App\Models\Sales;
use App\Models\SalesCommissionRule;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;

class UpsertSalesCommissionRuleRequest extends FormRequest
{
    /**
     * Admins set every sales' rate; anyone else only their own referrals'.
     */
    public function authorize(): Response
    {
        $user = $this->user();
        $sale = $this->route('sale');

        if ($user->can('commission_rules.manage_all')) {
            return Response::allow();
        }

        return $user->sales && $sale instanceof Sales && $sale->parent_sales_id === $user->sales->id
            ? Response::allow()
            : Response::deny('Anda hanya bisa mengatur komisi referral Anda sendiri.');
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $kepalaRule = $this->kepalaRuleCappingTheRate();

        return [
            'self_first_join_amount' => ['required', 'numeric', 'min:0', ...($kepalaRule ? ['max:'.$kepalaRule->firstJoinAmount()] : [])],
            'self_monthly_amount' => ['required', 'numeric', 'min:0', ...($kepalaRule ? ['max:'.(float) $kepalaRule->monthly_amount] : [])],
            'self_monthly_from_second_payment' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'self_first_join_amount.max' => 'Tidak boleh melebihi komisi First Join kepalanya (Rp :max).',
            'self_monthly_amount.max' => 'Tidak boleh melebihi komisi Bulanan kepalanya (Rp :max).',
        ];
    }

    /**
     * A referral's rate comes out of their kepala's own, so it can't exceed
     * the kepala's "self" rate (giving all of it away is fine).
     */
    private function kepalaRuleCappingTheRate(): ?SalesCommissionRule
    {
        $kepala = $this->route('sale')?->parentSales;

        if (! $kepala) {
            return null;
        }

        return $kepala->commissionRules()->where('type', 'self')->first()
            ?? new SalesCommissionRule(['first_join_amount' => 0, 'monthly_amount' => 0]);
    }
}
