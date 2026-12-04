<?php

use App\Models\Client;
use App\Models\Commission;
use App\Models\Invoice;
use App\Models\Package;
use App\Models\Sales;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

function createReportTestClient(Sales $sales): Client
{
    $package = Package::create([
        'name' => 'Paket Test',
        'price' => 100000,
        'is_active' => true,
    ]);

    return Client::create([
        'sales_id' => $sales->id,
        'package_id' => $package->id,
        'name' => 'Client Test',
        'status' => 'active',
        'joined_at' => now(),
    ]);
}

test('guests cannot access reports', function () {
    $this->get(route('reports.index'))->assertRedirect(route('login'));
});

test('a user without the reports permission cannot open the report', function () {
    $this->actingAs(User::factory()->create(['roles' => ['sales']]))
        ->get(route('reports.index'))
        ->assertForbidden();
});

test('an admin sees every active sales in the performance report, including sales with no commissions yet', function () {
    $withCommission = Sales::factory()->create(['name' => 'Sales Aktif']);
    $client = createReportTestClient($withCommission);
    Commission::create([
        'sales_id' => $withCommission->id,
        'client_id' => $client->id,
        'type' => 'monthly',
        'amount' => 15000,
        'status' => 'paid',
    ]);

    $withoutCommission = Sales::factory()->create(['name' => 'Sales Baru']);

    Sales::factory()->create(['name' => 'Sales Nonaktif', 'status' => 'inactive']);

    $this->actingAs(User::factory()->create(['roles' => ['admin']]))
        ->get(route('reports.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('reports/Index')
            // Only the 2 active sales show up — the inactive one is excluded.
            ->has('salesPerformance', 2)
            ->has('periodTrend', 12)
            ->has('typeBreakdown')
            ->has('potentialThisMonth')
            ->where('selectedYear', now()->year)
            ->where('selectedMonth', null)
        );
});

test('sales performance figures reflect this-month, all-time, and paid/pending totals correctly', function () {
    $sales = Sales::factory()->create(['name' => 'Sales Test']);
    $client = createReportTestClient($sales);

    Commission::create([
        'sales_id' => $sales->id,
        'client_id' => $client->id,
        'type' => 'first_join',
        'amount' => 50000,
        'status' => 'pending',
    ]);
    Commission::create([
        'sales_id' => $sales->id,
        'client_id' => $client->id,
        'type' => 'monthly',
        'amount' => 15000,
        'status' => 'paid',
    ]);

    $this->actingAs(User::factory()->create(['roles' => ['admin']]))
        ->get(route('reports.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('salesPerformance.0.name', 'Sales Test')
            ->where('salesPerformance.0.period_total', 65000)
            ->where('salesPerformance.0.all_time', 65000)
            ->where('salesPerformance.0.paid', 15000)
            ->where('salesPerformance.0.pending', 50000)
        );
});

test('filtering to a specific month switches the trend chart to a daily breakdown', function () {
    $sales = Sales::factory()->create(['name' => 'Sales Test']);
    $client = createReportTestClient($sales);

    Commission::create([
        'sales_id' => $sales->id,
        'client_id' => $client->id,
        'type' => 'monthly',
        'amount' => 15000,
        'status' => 'paid',
    ]);

    $now = now();

    $this->actingAs(User::factory()->create(['roles' => ['admin']]))
        ->get(route('reports.index', ['year' => $now->year, 'month' => $now->month]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('selectedYear', $now->year)
            ->where('selectedMonth', $now->month)
            ->has('periodTrend', $now->daysInMonth)
            ->where('salesPerformance.0.period_total', 15000)
        );
});

test('revenue and setoran reflect invoices actually paid within the period', function () {
    $sales = Sales::factory()->create(['name' => 'Sales Test']);
    $client = createReportTestClient($sales);

    $now = now();

    Invoice::create([
        'client_id' => $client->id,
        'period_month' => $now->month,
        'period_year' => $now->year,
        'amount' => 100000,
        'status' => 'paid',
        'due_date' => $now,
        'paid_at' => $now,
    ]);

    // Prepaid future period, also settled this month — still counts as
    // revenue now, since it's when the money actually came in.
    Invoice::create([
        'client_id' => $client->id,
        'period_month' => $now->copy()->addMonth()->month,
        'period_year' => $now->copy()->addMonth()->year,
        'amount' => 100000,
        'status' => 'paid',
        'due_date' => $now->copy()->addMonth(),
        'paid_at' => $now,
    ]);

    Commission::create([
        'sales_id' => $sales->id,
        'client_id' => $client->id,
        'type' => 'monthly',
        'amount' => 30000,
        'status' => 'paid',
    ]);

    $this->actingAs(User::factory()->create(['roles' => ['admin']]))
        ->get(route('reports.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('salesPerformance.0.revenue', 200000)
            ->where('salesPerformance.0.period_total', 30000)
            ->where('salesPerformance.0.setoran', 170000)
        );
});

test('filtering to a different year shows no commissions without erroring', function () {
    $sales = Sales::factory()->create(['name' => 'Sales Test']);
    $client = createReportTestClient($sales);

    Commission::create([
        'sales_id' => $sales->id,
        'client_id' => $client->id,
        'type' => 'monthly',
        'amount' => 15000,
        'status' => 'paid',
    ]);

    $pastYear = now()->year - 1;

    $this->actingAs(User::factory()->create(['roles' => ['admin']]))
        ->get(route('reports.index', ['year' => $pastYear]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('selectedYear', $pastYear)
            ->has('periodTrend', 12)
            ->where('salesPerformance.0.period_total', 0)
            ->where('salesPerformance.0.all_time', 15000)
        );
});
