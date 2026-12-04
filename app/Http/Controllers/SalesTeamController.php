<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreSalesTeamMemberRequest;
use App\Models\Commission;
use App\Models\Role;
use App\Models\Sales;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

class SalesTeamController extends Controller
{
    public function index(Request $request): Response
    {
        $sales = $request->user()->sales;

        abort_if(! $sales, 403);

        $now = Carbon::now();
        $children = $sales->childSales()
            ->with('user:id,name,email')
            ->withCount('clients')
            ->orderBy('name')
            ->get(['id', 'user_id', 'name', 'phone', 'status']);

        // One grouped query for the whole team, not one per member.
        $earnedThisMonth = Commission::query()
            ->whereIn('sales_id', $children->pluck('id'))
            ->whereBetween('created_at', [$now->copy()->startOfMonth(), $now->copy()->endOfMonth()])
            ->groupBy('sales_id')
            ->selectRaw('sales_id, sum(amount) as total')
            ->pluck('total', 'sales_id');

        return Inertia::render('sales/Team', [
            'isKepala' => $sales->parent_sales_id === null,
            'team' => $children->map(fn (Sales $child) => [
                ...$child->toArray(),
                'commission_this_month' => (float) ($earnedThisMonth[$child->id] ?? 0),
            ]),
        ]);
    }

    public function store(StoreSalesTeamMemberRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $kepala = $request->user()->sales;

        $user = User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'phone' => $data['phone'] ?? null,
            'password' => $data['password'],
            'roles' => [Role::SALES_REFERRAL],
        ]);

        Sales::query()->updateOrCreate(
            ['user_id' => $user->id],
            [
                'name' => $user->name,
                'phone' => $user->phone,
                'status' => 'active',
                'parent_sales_id' => $kepala->id,
            ],
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Anak buah berhasil ditambahkan.']);

        return to_route('sales.team.index');
    }
}
