<?php

use App\Models\Client;
use App\Models\CollectorList;
use App\Models\Commission;
use App\Models\Invoice;
use App\Models\Odp;
use App\Models\OdpPort;
use App\Models\Package;
use App\Models\Sales;
use App\Models\SalesCommissionRule;
use App\Models\Teknisi;
use App\Models\User;
use App\Models\WorkOrder;
use App\Notifications\CommissionPaid;
use App\Notifications\NewClientRegistered;
use App\Notifications\WorkOrderAssigned;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;

/**
 * Sum of a sales's commissions of one type for the given client.
 */
function flowCommissionTotal(Sales $sales, Client $client, string $type): float
{
    return (float) Commission::query()
        ->where('sales_id', $sales->id)
        ->where('client_id', $client->id)
        ->where('type', $type)
        ->sum('amount');
}

test('a client goes from sales pitch through installation to the second paid month, crediting commissions along the way', function () {
    Notification::fake();
    $this->travelTo(Carbon::create(2026, 11, 5, 9));

    $admin = User::factory()->create(['roles' => ['admin']]);
    $collector = User::factory()->create(['roles' => ['collector']]);

    $uplineSales = Sales::factory()->create(['user_id' => User::factory()->create(['roles' => ['sales']])->id]);
    $salesUser = User::factory()->create(['roles' => ['sales']]);
    $sales = Sales::factory()->create(['user_id' => $salesUser->id, 'parent_sales_id' => $uplineSales->id]);

    SalesCommissionRule::factory()->create(['sales_id' => $sales->id, 'type' => 'self', 'first_join_amount' => 50000, 'monthly_amount' => 10000]);
    // The upline keeps what's left of their own rate: 20.000 first join, 5.000 monthly.
    SalesCommissionRule::factory()->create(['sales_id' => $uplineSales->id, 'type' => 'self', 'first_join_amount' => 70000, 'monthly_amount' => 15000]);

    $package = Package::create(['name' => 'Paket 20 Mbps', 'price' => 150000, 'is_active' => true]);

    $teknisiUser = User::factory()->create(['roles' => ['teknisi']]);
    $teknisi = Teknisi::create(['user_id' => $teknisiUser->id, 'name' => 'Teknisi Lapangan', 'type' => 'psb']);
    $odp = Odp::factory()->create(['capacity_ports' => 8]);

    // 1. Pitching: sales signs up the client.
    $this->actingAs($salesUser)
        ->post(route('sales.clients.store'), [
            'package_id' => $package->id,
            'name' => 'Pak Budi',
            'phone' => '081234567890',
            'address' => 'Jl. Melati 1',
            'joined_at' => '2026-11-05',
        ])
        ->assertRedirect(route('sales.clients.index'));

    $client = Client::where('name', 'Pak Budi')->sole();

    expect($client->sales_id)->toBe($sales->id)
        ->and($client->odp_id)->toBeNull();

    Notification::assertSentTo($admin, NewClientRegistered::class);

    // 2. Mapping: admin schedules the installation work order.
    $this->actingAs($admin)
        ->post(route('teknisi.work-orders.store'), [
            'client_id' => $client->id,
            'teknisi_id' => $teknisi->id,
            'type' => 'psb',
            'status' => 'pending',
            'scheduled_at' => '2026-11-06 09:00:00',
        ])
        ->assertRedirect(route('teknisi.work-orders.index'));

    $workOrder = WorkOrder::where('client_id', $client->id)->sole();

    Notification::assertSentTo($teknisiUser, WorkOrderAssigned::class);

    // 3. Installation: the assigned teknisi completes it on site.
    $this->actingAs($teknisiUser)
        ->put(route('teknisi.work-orders.update', $workOrder), [
            'client_id' => $client->id,
            'teknisi_id' => $teknisi->id,
            'type' => 'psb',
            'status' => 'completed',
            'odp_id' => $odp->id,
            'port_number' => 2,
            'router_ip' => '10.10.0.25',
            'modem_sn' => 'ZTEG12345678',
            'power_redaman' => -20.5,
            'cable_used_m' => 80,
        ])
        ->assertRedirect(route('teknisi.work-orders.index'));

    // 3b. The office checks the job and ACCs it as clear.
    expect($workOrder->fresh()->status)->toBe('awaiting_approval');

    $this->actingAs($admin)
        ->patch(route('teknisi.work-orders.approve', $workOrder))
        ->assertSessionHasNoErrors();

    $workOrder->refresh();
    $client->refresh();

    expect($workOrder->completed_at)->not->toBeNull()
        ->and((float) $workOrder->total_cost)->toBe(0.0)
        ->and($client->odp_id)->toBe($odp->id)
        ->and($client->router_ip)->toBe('10.10.0.25')
        ->and($client->modem_sn)->toBe('ZTEG12345678')
        ->and(OdpPort::where('client_id', $client->id)->value('port_number'))->toBe(2);

    $collectorList = CollectorList::create(['name' => 'Rute Melati', 'collector_id' => $collector->id]);
    $client->update(['collector_list_id' => $collectorList->id]);

    // Joined 5 Nov: less than a month before November's due date, so
    // November isn't billed yet.
    $this->artisan('billing:generate-invoices', ['--month' => 11, '--year' => 2026])->assertSuccessful();

    expect(Invoice::where('client_id', $client->id)->exists())->toBeFalse();

    // 4. Month 1 (December): invoice generated, paid in two cash instalments.
    $this->travelTo(Carbon::create(2026, 12, 5, 9));
    $this->artisan('billing:generate-invoices', ['--month' => 12, '--year' => 2026])->assertSuccessful();

    $firstInvoice = Invoice::where('client_id', $client->id)->sole();

    expect((float) $firstInvoice->amount)->toBe(150000.0)
        ->and($firstInvoice->status)->toBe('unpaid');

    $this->actingAs($collector)
        ->post(route('billing.invoices.pay-cash', $firstInvoice), [
            'items' => [['invoice_id' => $firstInvoice->id, 'amount' => 100000]],
        ])
        ->assertRedirect();

    expect($firstInvoice->fresh()->status)->toBe('unpaid')
        ->and(Commission::count())->toBe(0);

    $this->actingAs($collector)
        ->post(route('billing.invoices.pay-cash', $firstInvoice), [
            'items' => [['invoice_id' => $firstInvoice->id, 'amount' => 50000]],
        ])
        ->assertRedirect();

    expect($firstInvoice->fresh()->status)->toBe('paid')
        ->and(flowCommissionTotal($sales, $client, 'first_join'))->toBe(50000.0)
        ->and(flowCommissionTotal($sales, $client, 'monthly'))->toBe(10000.0)
        ->and(flowCommissionTotal($uplineSales, $client, 'first_join'))->toBe(20000.0)
        ->and(flowCommissionTotal($uplineSales, $client, 'monthly'))->toBe(5000.0);

    // 5. Month 2 (January): only the monthly commission is credited again.
    $this->travelTo(Carbon::create(2027, 1, 18, 10));

    $this->artisan('billing:generate-invoices', ['--month' => 1, '--year' => 2027])->assertSuccessful();

    $secondInvoice = Invoice::where('client_id', $client->id)->where('period_month', 1)->sole();

    $this->actingAs($collector)
        ->post(route('billing.invoices.pay-cash', $secondInvoice), [
            'items' => [['invoice_id' => $secondInvoice->id, 'amount' => 150000]],
        ])
        ->assertRedirect();

    expect($secondInvoice->fresh()->status)->toBe('paid')
        ->and(flowCommissionTotal($sales, $client, 'first_join'))->toBe(50000.0)
        ->and(flowCommissionTotal($sales, $client, 'monthly'))->toBe(20000.0)
        ->and(flowCommissionTotal($uplineSales, $client, 'first_join'))->toBe(20000.0)
        ->and(flowCommissionTotal($uplineSales, $client, 'monthly'))->toBe(10000.0)
        ->and(Commission::where('invoice_id', $secondInvoice->id)->count())->toBe(2);

    // 6. Admin pays out the sales's commissions.
    $salesCommissions = Commission::where('sales_id', $sales->id)->get();

    foreach ($salesCommissions as $commission) {
        $this->actingAs($admin)
            ->patch(route('sales.commissions.mark-paid', $commission))
            ->assertRedirect();
    }

    expect(Commission::where('sales_id', $sales->id)->where('status', 'paid')->sum('amount'))->toEqual(70000);

    Notification::assertSentTo($salesUser, CommissionPaid::class);
});
