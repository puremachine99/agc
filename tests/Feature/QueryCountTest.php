<?php

use App\Models\Client;
use App\Models\Commission;
use App\Models\Invoice;
use App\Models\Package;
use App\Models\Payment;
use App\Models\Sales;
use App\Models\SalesCommissionRule;
use App\Models\User;
use App\Services\CommissionService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->travelTo(Carbon::create(2026, 11, 15, 10));
});

/**
 * Number of SQL queries a callback runs.
 */
function countQueries(Closure $callback): int
{
    DB::flushQueryLog();
    DB::enableQueryLog();
    $callback();
    $count = count(DB::getQueryLog());
    DB::disableQueryLog();

    return $count;
}

/**
 * A sales with rules, one client, an unpaid and a paid invoice this month,
 * and a commission — everything the report and team pages aggregate.
 */
function seedSalesWithActivity(?Sales $parent = null): Sales
{
    $sales = Sales::factory()->create($parent ? ['parent_sales_id' => $parent->id] : []);
    $package = Package::firstOrCreate(['name' => 'Paket Hitung'], ['price' => 100000, 'is_active' => true]);

    SalesCommissionRule::factory()->create(['sales_id' => $sales->id, 'type' => 'self', 'first_join_amount' => 0, 'monthly_amount' => 10000, 'monthly_from_second_payment' => true]);

    foreach ([1, 2] as $n) {
        $client = Client::create([
            'sales_id' => $sales->id, 'package_id' => $package->id, 'name' => "Client {$sales->id}-{$n}",
            'status' => 'active', 'billing_due_day' => 10, 'joined_at' => '2026-01-01',
        ]);

        $paid = Invoice::create(['client_id' => $client->id, 'period_month' => 10, 'period_year' => 2026, 'amount' => 100000, 'status' => 'paid', 'due_date' => '2026-10-10', 'paid_at' => '2026-10-09']);
        Invoice::create(['client_id' => $client->id, 'period_month' => 11, 'period_year' => 2026, 'amount' => 100000, 'status' => 'unpaid', 'due_date' => '2026-11-10']);

        Commission::create(['sales_id' => $sales->id, 'client_id' => $client->id, 'invoice_id' => $paid->id, 'type' => 'monthly', 'amount' => 10000, 'status' => 'pending']);
    }

    return $sales;
}

test('the report page runs the same number of queries however many sales exist', function () {
    $admin = User::factory()->create(['roles' => ['admin']]);

    seedSalesWithActivity();
    seedSalesWithActivity();

    // Warm-up: the first request also resolves the user's roles once.
    $this->actingAs($admin)->get(route('reports.index'))->assertOk();

    $few = countQueries(fn () => $this->actingAs($admin)->get(route('reports.index'))->assertOk());

    foreach (range(1, 6) as $ignored) {
        seedSalesWithActivity(Sales::query()->first());
    }

    $many = countQueries(fn () => $this->actingAs($admin)->get(route('reports.index'))->assertOk());

    expect($many)->toBe($few);
});

test('the report page numbers stay correct after batching', function () {
    $admin = User::factory()->create(['roles' => ['admin']]);
    $sales = seedSalesWithActivity();

    // Paid at the very end of the month and at the very start of the next must land in the right buckets.
    $client = $sales->clients()->first();
    Invoice::create(['client_id' => $client->id, 'period_month' => 9, 'period_year' => 2026, 'amount' => 70000, 'status' => 'paid', 'due_date' => '2026-09-10', 'paid_at' => '2026-09-30 23:59:59']);
    Invoice::create(['client_id' => $client->id, 'period_month' => 8, 'period_year' => 2026, 'amount' => 30000, 'status' => 'paid', 'due_date' => '2026-08-10', 'paid_at' => '2026-10-01 00:00:00']);

    $this->actingAs($admin)
        ->get(route('reports.index', ['year' => 2026]))
        ->assertInertia(fn ($page) => $page
            ->where('salesPerformance.0.revenue', 300000)
            ->where('salesPerformance.0.all_time', 20000)
            ->where('salesPerformance.0.pending', 20000)
            ->where('revenueTrend.8.paid', 70000)
            ->where('revenueTrend.9.paid', 230000)
            ->where('revenueTrend.10.paid', 0));

    $this->actingAs($admin)
        ->get(route('reports.index', ['year' => 2026, 'month' => 10]))
        ->assertInertia(fn ($page) => $page
            ->where('revenueTrend.0.paid', 30000)
            ->where('revenueTrend.8.paid', 200000)
            ->where('salesPerformance.0.revenue', 230000));
});

test('the potential commission estimate matches the per-invoice estimate with a fixed number of queries', function () {
    $service = app(CommissionService::class);

    seedSalesWithActivity();
    seedSalesWithActivity(Sales::query()->first());

    $unpaid = fn () => Invoice::query()->where('status', 'unpaid')->get(['id', 'client_id']);

    $perInvoice = $unpaid()->sum(fn (Invoice $invoice) => $service->estimateMonthly($invoice->load('client.sales.parentSales')));
    $batched = $service->estimateMonthlyTotal($unpaid());

    expect($batched)->toBe((float) $perInvoice);

    $few = countQueries(fn () => $service->estimateMonthlyTotal($unpaid()));

    foreach (range(1, 5) as $ignored) {
        seedSalesWithActivity(Sales::query()->first());
    }

    expect(countQueries(fn () => $service->estimateMonthlyTotal($unpaid())))->toBe($few);
});

test('the team page runs the same number of queries however big the team is', function () {
    $kepala = Sales::factory()->create();
    $user = User::factory()->create(['roles' => ['sales']]);
    $kepala->update(['user_id' => $user->id]);

    seedSalesWithActivity($kepala);

    // Warm-up: the first request also resolves the user's roles once.
    $this->actingAs($user)->get(route('sales.team.index'))->assertOk();

    $few = countQueries(fn () => $this->actingAs($user)->get(route('sales.team.index'))->assertOk());

    foreach (range(1, 5) as $ignored) {
        seedSalesWithActivity($kepala);
    }

    $many = countQueries(fn () => $this->actingAs($user)->get(route('sales.team.index'))->assertOk());

    expect($many)->toBe($few);
});

test('crediting many months of history does not query per invoice', function () {
    $service = app(CommissionService::class);
    $sales = seedSalesWithActivity();

    $build = function (int $months) use ($sales): Client {
        $client = Client::create([
            'sales_id' => $sales->id, 'package_id' => Package::first()->id, 'name' => "Riwayat {$months}",
            'status' => 'active', 'billing_due_day' => 10, 'joined_at' => '2025-01-01',
        ]);

        foreach (range(1, $months) as $month) {
            $paidAt = Carbon::create(2025, $month, 5);
            $invoice = Invoice::create(['client_id' => $client->id, 'period_month' => $month, 'period_year' => 2025, 'amount' => 100000, 'status' => 'paid', 'due_date' => $paidAt, 'paid_at' => $paidAt]);
            Payment::create(['invoice_id' => $invoice->id, 'method' => 'cash', 'amount' => 100000, 'is_history' => true, 'paid_at' => $paidAt]);
        }

        return $client;
    };

    $shortClient = $build(2);
    $longClient = $build(10);

    // The two commission writes per credited month are inherent; everything else must not grow.
    $short = countQueries(fn () => $service->creditHistory($shortClient->fresh()));
    $long = countQueries(fn () => $service->creditHistory($longClient->fresh()));

    $extraMonths = 10 - 2;

    // Each extra month costs exactly one commission insert (self rule only here); the first month earns nothing under "from the second payment".
    expect($long - $short)->toBe($extraMonths);
    expect(Commission::where('client_id', $longClient->id)->count())->toBe(9);
});

test('the client list runs the same number of queries however many clients are on the page', function () {
    $admin = User::factory()->create(['roles' => ['admin']]);
    $sales = Sales::factory()->create();
    $package = Package::create(['name' => 'Paket Daftar', 'price' => 100000, 'is_active' => true]);

    $make = fn (int $n) => Client::create([
        'sales_id' => $sales->id, 'package_id' => $package->id, 'name' => "Client {$n}",
        'router_ip' => "10.0.0.{$n}", 'modem_sn' => "SN{$n}", 'status' => 'active', 'joined_at' => '2026-01-01',
    ]);

    foreach (range(1, 3) as $n) {
        $make($n);
    }

    $this->actingAs($admin)->get(route('clients.index'))->assertOk();
    $few = countQueries(fn () => $this->actingAs($admin)->get(route('clients.index'))->assertOk());

    foreach (range(4, 20) as $n) {
        $make($n);
    }

    expect(countQueries(fn () => $this->actingAs($admin)->get(route('clients.index'))->assertOk()))->toBe($few);
});
