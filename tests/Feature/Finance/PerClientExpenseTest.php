<?php

use App\Models\Client;
use App\Models\DamageItem;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\Sales;
use App\Models\Teknisi;
use App\Models\User;
use App\Models\WorkOrder;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(fn () => Carbon::setTestNow('2026-12-02'));

function perClientClient(): Client
{
    return Client::create([
        'sales_id' => Sales::factory()->create()->id,
        'name' => 'Client Baru',
        'status' => Client::STATUS_PENDING_INSTALLATION,
        'joined_at' => now(),
    ]);
}

test('installation material is booked against the client and adds up to its capital cost', function () {
    $admin = User::factory()->create(['roles' => ['admin']]);
    $client = perClientClient();

    foreach (['modem' => 250000, 'adaptor' => 50000, 'kabel' => 100000] as $category => $amount) {
        $this->actingAs($admin)
            ->post(route('finance.expenses.store'), [
                'spent_at' => '2026-12-02',
                'category' => $category,
                'client_id' => $client->id,
                'amount' => $amount,
            ])
            ->assertSessionHasNoErrors();
    }

    expect((float) Expense::where('client_id', $client->id)->sum('amount'))->toBe(400000.0);

    $this->actingAs($admin)
        ->get(route('finance.operasional', ['year' => 2026, 'month' => 12]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('expenses.0.client.name', 'Client Baru')
            ->has('categoryTotals', 3));

    $this->actingAs($admin)
        ->get(route('finance.dashboard', ['year' => 2026]))
        ->assertInertia(fn (Assert $page) => $page->where('totals.operational', 400000));
});

test('a per-client category needs a client, a fixed one does not', function () {
    $admin = User::factory()->create(['roles' => ['admin']]);

    $this->actingAs($admin)
        ->post(route('finance.expenses.store'), ['spent_at' => '2026-12-02', 'category' => 'modem', 'amount' => 250000])
        ->assertSessionHasErrors('client_id');

    $this->actingAs($admin)
        ->post(route('finance.expenses.store'), ['spent_at' => '2026-12-02', 'category' => 'bulanan_bank', 'amount' => 15000])
        ->assertSessionHasNoErrors();
});

test('the admin adds an own category and can switch it off without losing old expenses', function () {
    $admin = User::factory()->create(['roles' => ['admin']]);

    $this->actingAs($admin)
        ->post(route('finance.expense-categories.store'), ['name' => 'Perawatan Genset', 'group' => 'fixed'])
        ->assertSessionHasNoErrors();

    $category = ExpenseCategory::where('name', 'Perawatan Genset')->sole();

    expect($category->key)->toBe('perawatan_genset');

    $this->actingAs($admin)
        ->post(route('finance.expenses.store'), ['spent_at' => '2026-12-02', 'category' => $category->key, 'amount' => 90000])
        ->assertSessionHasNoErrors();

    $this->actingAs($admin)
        ->put(route('finance.expense-categories.update', $category), ['name' => 'Perawatan Genset', 'group' => 'fixed', 'is_active' => false])
        ->assertSessionHasNoErrors();

    $this->actingAs($admin)
        ->post(route('finance.expenses.store'), ['spent_at' => '2026-12-02', 'category' => $category->key, 'amount' => 1])
        ->assertSessionHasErrors('category');

    expect(ExpenseCategory::labels())->toHaveKey('perawatan_genset', 'Perawatan Genset');
});

test('closing a job books its priced options as the client expenses, once', function () {
    $user = User::factory()->create(['roles' => ['teknisi']]);
    $teknisi = Teknisi::create(['user_id' => $user->id, 'name' => 'Teknisi', 'type' => 'maintenance']);
    $client = perClientClient();
    $router = DamageItem::create(['name' => 'Router tambahan', 'category' => 'equipment', 'expense_category' => 'perangkat_dipinjamkan', 'cost' => 180000, 'is_active' => true]);
    $check = DamageItem::create(['name' => 'Cek kabel', 'category' => 'repair', 'cost' => 0, 'is_active' => true]);
    $workOrder = WorkOrder::create(['client_id' => $client->id, 'teknisi_id' => $teknisi->id, 'type' => 'maintenance', 'status' => 'in_progress']);

    $this->actingAs($user)->put(route('teknisi.work-orders.update', $workOrder), [
        'client_id' => $client->id,
        'teknisi_id' => $teknisi->id,
        'type' => 'maintenance',
        'status' => 'completed',
        'items' => [['damage_item_id' => $router->id], ['damage_item_id' => $check->id]],
    ])->assertSessionHasNoErrors();

    expect(Expense::count())->toBe(0);

    $this->actingAs(User::factory()->create(['roles' => ['admin']]))
        ->patch(route('teknisi.work-orders.approve', $workOrder))
        ->assertSessionHasNoErrors();

    $expense = Expense::sole();

    expect($expense->category)->toBe('perangkat_dipinjamkan')
        ->and($expense->client_id)->toBe($client->id)
        ->and($expense->work_order_id)->toBe($workOrder->id)
        ->and($expense->amount)->toBe(180000.0)
        ->and($workOrder->fresh()->total_cost)->toBe(0.0);
});

test('a freelance fee is booked under wages when the job closes, an own teknisi without overtime books nothing', function () {
    $admin = User::factory()->create(['roles' => ['admin']]);
    $freelancer = Teknisi::create(['user_id' => User::factory()->create()->id, 'name' => 'Pak Joko', 'type' => 'psb', 'employment' => 'freelance']);
    $employee = Teknisi::create(['user_id' => User::factory()->create()->id, 'name' => 'Andi', 'type' => 'psb', 'employment' => 'employee']);
    $client = perClientClient();

    foreach ([[$freelancer, 125000], [$employee, null]] as [$teknisi, $labor]) {
        $this->actingAs($admin)->post(route('teknisi.work-orders.store'), [
            'client_id' => $client->id,
            'teknisi_id' => $teknisi->id,
            'type' => 'jaringan',
            'status' => 'completed',
            'labor_cost' => $labor,
            'route_latitude' => -7.25,
            'route_longitude' => 112.75,
            'route_note' => 'Tarik dari ODP depan masjid',
        ])->assertSessionHasNoErrors();
    }

    $expense = Expense::sole();

    expect($expense->category)->toBe('gaji')
        ->and($expense->amount)->toBe(125000.0)
        ->and($expense->description)->toContain('Upah freelance Pak Joko')
        ->and(WorkOrder::where('teknisi_id', $freelancer->id)->sole()->total_cost)->toBe(125000.0)
        ->and(WorkOrder::where('teknisi_id', $freelancer->id)->sole()->route_note)->toBe('Tarik dari ODP depan masjid');
});

test('last month recurring expenses are copied into the chosen month once, on the same day', function () {
    $admin = User::factory()->create(['roles' => ['admin']]);
    $rent = Expense::factory()->create(['spent_at' => '2026-10-31', 'category' => 'sewa', 'amount' => 1500000, 'is_recurring' => true]);
    Expense::factory()->create(['spent_at' => '2026-10-05', 'category' => 'transportasi', 'amount' => 50000, 'is_recurring' => false]);

    foreach ([1, 2] as $attempt) {
        $this->actingAs($admin)
            ->post(route('finance.expenses.copy-recurring'), ['year' => 2026, 'month' => 11])
            ->assertRedirect(route('finance.operasional', ['year' => 2026, 'month' => 11]));
    }

    $copy = Expense::whereMonth('spent_at', 11)->sole();

    expect($copy->spent_at->toDateString())->toBe('2026-11-30')
        ->and($copy->amount)->toBe(1500000.0)
        ->and($copy->is_recurring)->toBeTrue()
        ->and($copy->recurring_source_id)->toBe($rent->id);
});
