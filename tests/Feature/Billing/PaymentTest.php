<?php

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

test('guests cannot access payment index', function () {
    $this->get(route('billing.payments'))->assertRedirect(route('login'));
});

test('payment index renders with client and collector info', function () {
    $salesId = DB::table('sales')->insertGetId([
        'user_id' => User::factory()->create()->id,
        'name' => 'Sales Test',
        'status' => 'active',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $packageId = DB::table('packages')->insertGetId([
        'name' => 'Paket Test',
        'price' => 100000,
        'is_active' => true,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $clientId = DB::table('clients')->insertGetId([
        'sales_id' => $salesId,
        'package_id' => $packageId,
        'name' => 'Client Test',
        'status' => 'active',
        'joined_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $invoiceId = DB::table('invoices')->insertGetId([
        'client_id' => $clientId,
        'period_month' => 7,
        'period_year' => 2026,
        'amount' => 100000,
        'status' => 'paid',
        'due_date' => now(),
        'paid_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $collector = User::factory()->create(['roles' => ['collector']]);

    DB::table('payments')->insert([
        'invoice_id' => $invoiceId,
        'collector_id' => $collector->id,
        'method' => 'cash',
        'amount' => 100000,
        'paid_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->actingAs(User::factory()->create())
        ->get(route('billing.payments'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('billing/Payments')
            ->has('payments.data', 1)
            ->where('payments.total', 1)
            ->where('payments.data.0.method', 'cash')
            ->where('payments.data.0.invoice.client.name', 'Client Test')
            ->where('payments.data.0.collector.name', $collector->name)
            ->where('stats.cash', 100000),
        );
});
