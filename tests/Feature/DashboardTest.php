<?php

use App\Models\Client;
use App\Models\CollectorList;
use App\Models\Complaint;
use App\Models\Invoice;
use App\Models\Package;
use App\Models\Payment;
use App\Models\Sales;
use App\Models\Teknisi;
use App\Models\User;
use App\Models\WorkOrder;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(fn () => Carbon::setTestNow('2026-08-20 10:00:00'));

function createDashboardClient(?Sales $sales = null, string $status = 'active'): Client
{
    $package = Package::create(['name' => 'Paket Test', 'price' => 100000, 'is_active' => true]);

    return Client::create([
        'sales_id' => ($sales ?? Sales::factory()->create())->id,
        'package_id' => $package->id,
        'name' => 'Client Dashboard',
        'status' => $status,
        'billing_due_day' => 15,
        'joined_at' => now(),
    ]);
}

function createDashboardInvoice(Client $client, string $status, string $dueDate = '2026-08-15'): Invoice
{
    return Invoice::create([
        'client_id' => $client->id,
        'period_month' => 8,
        'period_year' => 2026,
        'amount' => 100000,
        'status' => $status,
        'due_date' => $dueDate,
        'paid_at' => $status === 'paid' ? now() : null,
    ]);
}

test('guests are redirected to the login page', function () {
    $response = $this->get(route('dashboard'));
    $response->assertRedirect(route('login'));
});

test('authenticated users can visit the dashboard', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    $response = $this->get(route('dashboard'));
    $response->assertOk();
});

test('an admin sees the company-wide summary', function () {
    $paidClient = createDashboardClient();
    $unpaidClient = createDashboardClient();
    createDashboardClient(status: 'inactive');

    $paid = createDashboardInvoice($paidClient, 'paid');
    createDashboardInvoice($unpaidClient, 'unpaid');

    Payment::create(['invoice_id' => $paid->id, 'method' => 'cash', 'amount' => 100000, 'paid_at' => now()]);
    Complaint::create(['client_id' => $paidClient->id, 'subject' => 'Lambat', 'description' => '-', 'status' => 'open']);
    WorkOrder::create(['client_id' => $paidClient->id, 'type' => 'maintenance', 'status' => 'pending']);

    $this->actingAs(User::factory()->create(['roles' => ['admin']]))
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('Dashboard')
            ->where('admin.active_clients', 2)
            ->where('admin.new_clients_this_month', 3)
            ->where('admin.invoices.count', 2)
            ->where('admin.invoices.paid_count', 1)
            ->where('admin.invoices.unpaid_total', 100000)
            ->where('admin.overdue_count', 1)
            ->where('admin.income_this_month', 100000)
            ->has('admin.income_trend', 12)
            ->where('admin.income_last_month', 0)
            ->has('admin.overdue_invoices', 1)
            ->where('admin.overdue_invoices.0.client.name', 'Client Dashboard')
            ->has('admin.latest_complaints', 1)
            ->where('admin.latest_complaints.0.subject', 'Lambat')
            ->where('admin.open_complaints', 1)
            ->where('admin.active_work_orders', 1)
            ->where('sales', null)
            ->where('teknisi', null)
            ->where('collector', null),
        );
});

test('a sales user sees their own clients and earnings, not the admin summary', function () {
    $sales = Sales::factory()->create();
    createDashboardClient($sales);
    createDashboardClient($sales, 'inactive');
    createDashboardClient();
    $sales->user->update(['roles' => ['sales']]);

    $this->actingAs($sales->user)
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('admin', null)
            ->where('sales.clients_count', 2)
            ->where('sales.active_clients', 1)
            ->has('sales.revenue')
            ->has('sales.setoran'),
        );
});

test('a teknisi sees their own work order load', function () {
    $user = User::factory()->create(['roles' => ['teknisi']]);
    $teknisi = Teknisi::create(['user_id' => $user->id, 'name' => 'Teknisi', 'type' => 'psb']);
    $client = createDashboardClient();

    WorkOrder::create(['client_id' => $client->id, 'teknisi_id' => $teknisi->id, 'type' => 'psb', 'status' => 'pending']);
    WorkOrder::create(['client_id' => $client->id, 'teknisi_id' => $teknisi->id, 'type' => 'psb', 'status' => 'in_progress']);
    WorkOrder::create(['client_id' => $client->id, 'teknisi_id' => $teknisi->id, 'type' => 'psb', 'status' => 'completed', 'completed_at' => now()]);
    WorkOrder::create(['client_id' => $client->id, 'type' => 'psb', 'status' => 'pending']);

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('teknisi.pending', 1)
            ->where('teknisi.in_progress', 1)
            ->where('teknisi.completed_this_month', 1)
            ->has('teknisi.upcoming', 2),
        );
});

test('a collector sees what is due on their own collection list', function () {
    $collector = User::factory()->create(['roles' => ['collector']]);
    $list = CollectorList::create(['name' => 'List A', 'collector_id' => $collector->id]);

    $assigned = createDashboardClient();
    $assigned->update(['collector_list_id' => $list->id]);
    $paid = createDashboardInvoice($assigned, 'paid');
    createDashboardInvoice(createDashboardClient(), 'unpaid');

    $dueClient = createDashboardClient();
    $dueClient->update(['collector_list_id' => $list->id]);
    createDashboardInvoice($dueClient, 'unpaid', '2026-08-22');

    Payment::create(['invoice_id' => $paid->id, 'collector_id' => $collector->id, 'method' => 'cash', 'amount' => 100000, 'paid_at' => now()]);

    $this->actingAs($collector)
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('collector.due_count', 1)
            ->has('collector.due_list', 1)
            ->where('collector.due_total', 100000)
            ->where('collector.cash_this_month', 100000),
        );
});

test('bare adminstb prefix redirects to the dashboard', function () {
    $this->get('/adminstb')->assertRedirect('/adminstb/dashboard');
});

test('an admin gets money, people, schedule, the queues waiting on them and the network', function () {
    $client = createDashboardClient();
    createDashboardClient(status: 'pending_installation');
    $paid = createDashboardInvoice($client, 'paid');
    Payment::create(['invoice_id' => $paid->id, 'method' => 'transfer', 'amount' => 100000, 'paid_at' => now()]);

    $teknisi = Teknisi::create(['user_id' => User::factory()->create()->id, 'name' => 'Budi', 'type' => 'psb']);
    WorkOrder::create(['client_id' => $client->id, 'teknisi_id' => $teknisi->id, 'type' => 'maintenance', 'status' => 'pending', 'scheduled_at' => '2026-08-25 09:00:00']);
    WorkOrder::create(['client_id' => $client->id, 'type' => 'psb', 'status' => 'pending']);
    WorkOrder::create(['client_id' => $client->id, 'teknisi_id' => $teknisi->id, 'type' => 'maintenance', 'status' => 'awaiting_approval', 'scheduled_at' => '2026-09-02 09:00:00']);

    $this->actingAs(User::factory()->create(['roles' => ['admin']]))
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('finance.this_month.received', 100000)
            ->has('finance.trend', 12)
            ->where('finance.trend.11.received', 100000)
            ->has('finance.position.receivable')
            ->where('people.clients.active', 1)
            ->where('people.clients.pending_installation', 1)
            ->has('people.growth', 12)
            ->where('people.teknisi_load.0.name', 'Budi')
            ->where('people.teknisi_load.0.open', 2)
            ->where('schedule.month', '2026-08')
            ->has('schedule.events', 1)
            ->where('schedule.events.0.teknisi.0.name', 'Budi')
            ->where('schedule.unscheduled_count', 1)
            ->has('schedule.teknisi_options', 1)
            ->where('attention', fn ($items) => collect($items)->firstWhere('key', 'work_orders_awaiting_approval')['count'] === 1
                && collect($items)->firstWhere('key', 'clients_pending_installation')['count'] === 1)
            ->has('network.ports_capacity'));
});

test('the schedule calendar can be moved to another month', function () {
    $client = createDashboardClient();
    WorkOrder::create(['client_id' => $client->id, 'type' => 'psb', 'status' => 'pending', 'scheduled_at' => '2026-09-02 09:00:00']);

    $this->actingAs(User::factory()->create(['roles' => ['admin']]))
        ->get(route('dashboard', ['schedule' => '2026-09']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('schedule.month', '2026-09')
            ->has('schedule.events', 1));
});

test('a teknisi only sees their own jobs on the calendar and none of the company figures', function () {
    $user = User::factory()->create(['roles' => ['teknisi']]);
    $teknisi = Teknisi::create(['user_id' => $user->id, 'name' => 'Saya', 'type' => 'psb']);
    $other = Teknisi::create(['user_id' => User::factory()->create()->id, 'name' => 'Lain', 'type' => 'psb']);
    $client = createDashboardClient();

    WorkOrder::create(['client_id' => $client->id, 'partner_teknisi_id' => $teknisi->id, 'teknisi_id' => $other->id, 'type' => 'psb', 'status' => 'pending', 'scheduled_at' => '2026-08-21 09:00:00']);
    WorkOrder::create(['client_id' => $client->id, 'teknisi_id' => $other->id, 'type' => 'psb', 'status' => 'pending', 'scheduled_at' => '2026-08-22 09:00:00']);

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('finance', null)
            ->where('people', null)
            ->where('network', null)
            ->has('schedule.events', 1)
            ->where('schedule.teknisi_options', [])
            ->where('attention', []));
});
