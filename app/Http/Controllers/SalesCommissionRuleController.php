<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpsertSalesCommissionRuleRequest;
use App\Models\Sales;
use App\Services\KepalaCommissionShare;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Commission rules per sales: each sales' "self" rule, what they earn on
 * their own clients. A kepala's share of a referral's clients isn't set
 * anywhere: it's the kepala's own rate minus the referral's
 * (see {@see KepalaCommissionShare}).
 */
class SalesCommissionRuleController extends Controller
{
    public function index(Request $request): Response
    {
        $sales = $this->ownSales($request);

        return Inertia::render('sales/CommissionRules', [
            'sales' => Sales::query()
                // A kepala sees their own row plus their referrals', whose
                // rate they negotiate.
                ->when($sales, fn ($query) => $query->where('id', $sales->id)->orWhere('parent_sales_id', $sales->id))
                ->with(['commissionRules' => fn ($query) => $query->where('type', 'self'), 'parentSales:id,name'])
                ->orderBy('name')
                ->get(['id', 'parent_sales_id', 'name', 'status']),
            'ownSalesId' => $sales?->id,
        ]);
    }

    /**
     * Admins set every sales' rate. A kepala without "manage all" sets only
     * their own referrals' rates, capped at their own; nobody sets their own
     * (see the request).
     */
    public function upsert(UpsertSalesCommissionRuleRequest $request, Sales $sale): RedirectResponse
    {
        $data = $request->validated();

        $sale->commissionRules()->updateOrCreate(['type' => 'self'], [
            'first_join_amount' => $data['self_first_join_amount'],
            'monthly_amount' => $data['self_monthly_amount'],
            'monthly_from_second_payment' => $request->boolean('self_monthly_from_second_payment'),
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Aturan komisi berhasil disimpan.']);

        return to_route('sales.commission-rules');
    }

    private function ownSales(Request $request): ?Sales
    {
        $user = $request->user();

        return $user->can('commission_rules.manage_all') ? null : $user->sales;
    }
}
