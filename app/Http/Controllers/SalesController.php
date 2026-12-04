<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateSalesRequest;
use App\Models\Sales;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class SalesController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('sales/Index', [
            'sales' => Sales::query()
                ->with(['user:id,name,email', 'parentSales:id,name'])
                ->withCount(['clients', 'childSales'])
                ->orderBy('name')
                ->get(['id', 'user_id', 'parent_sales_id', 'name', 'phone', 'bank_name', 'bank_account_number', 'bank_account_name', 'status'])
                ->each(fn (Sales $sales) => $sales->setAttribute('can_delete', $sales->deletionBlocker() === null)),
            'kepalaOptions' => Sales::query()
                ->whereNull('parent_sales_id')
                ->orderBy('name')
                ->get(['id', 'name']),
        ]);
    }

    public function update(UpdateSalesRequest $request, Sales $sale): RedirectResponse
    {
        $sale->update($request->validated());
        $sale->syncUserRole();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Data sales berhasil diperbarui.']);

        return to_route('sales.index');
    }

    /**
     * Erase a sales profile entered by mistake. Refused as soon as it has
     * any client, commission or referral, so no history is ever lost; the
     * user account itself stays.
     */
    public function destroy(Sales $sale): RedirectResponse
    {
        $blocker = $sale->deletionBlocker();

        if ($blocker !== null) {
            throw ValidationException::withMessages(['sales' => $blocker]);
        }

        $sale->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => "Sales {$sale->name} dihapus permanen."]);

        return to_route('sales.index');
    }
}
