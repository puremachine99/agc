<?php

use App\Models\BudgetItem;
use App\Models\Expense;
use App\Models\User;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();
    Carbon::setTestNow('2026-08-20');
    $this->admin = User::factory()->create(['roles' => ['admin']]);
});

test('the budget compares each category with the month expenses according to its nature', function () {
    BudgetItem::factory()->create(['category' => 'listrik', 'amount' => 500000]);
    BudgetItem::factory()->create(['category' => 'gaji', 'amount' => 400000]);
    BudgetItem::factory()->create(['category' => 'perawatan_alat', 'amount' => 300000, 'direction' => 'min']);
    Expense::factory()->create(['spent_at' => '2026-08-05', 'category' => 'listrik', 'amount' => 600000]);
    Expense::factory()->create(['spent_at' => '2026-08-06', 'category' => 'gaji', 'amount' => 400000]);
    Expense::factory()->create(['spent_at' => '2026-08-07', 'category' => 'perawatan_alat', 'amount' => 100000]);
    Expense::factory()->create(['spent_at' => '2026-08-08', 'category' => 'sewa', 'amount' => 50000]);
    Expense::factory()->create(['spent_at' => '2026-07-05', 'category' => 'listrik', 'amount' => 900000]);

    $this->actingAs($this->admin)
        ->get(route('finance.operasional'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('budget.items.0.category', 'listrik')
            ->where('budget.items.0.actual', 600000)
            ->where('budget.items.0.status', 'over')
            ->where('budget.items.1.status', 'ok')
            ->where('budget.items.2.status', 'under')
            ->has('budget.unbudgeted', 1)
            ->where('budget.unbudgeted.0.actual', 50000));
});

test('a mandatory line with nothing spent is unpaid, an optional one is fine', function () {
    BudgetItem::factory()->create(['category' => 'bandwidth', 'amount' => 600000, 'is_mandatory' => true]);
    BudgetItem::factory()->create(['category' => 'transportasi', 'amount' => 100000]);

    $this->actingAs($this->admin)
        ->get(route('finance.operasional', ['year' => 2026, 'month' => 7]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('budget.items.0.status', 'unpaid')
            ->where('budget.items.1.status', 'ok'));

    $this->actingAs($this->admin)
        ->get(route('finance.operasional', ['year' => 2026, 'month' => 9]))
        ->assertInertia(fn (Assert $page) => $page->where('budget.items.0.status', 'upcoming'));
});

test('filling the template marks fixed categories as mandatory', function () {
    Expense::factory()->create(['spent_at' => '2026-07-10', 'category' => 'gaji', 'amount' => 2400000]);
    Expense::factory()->create(['spent_at' => '2026-07-11', 'category' => 'lainnya', 'amount' => 50000]);

    $this->actingAs($this->admin)
        ->post(route('finance.budget-items.from-month'), ['year' => 2026, 'month' => 7, 'categories' => ['gaji', 'lainnya']])
        ->assertSessionHasNoErrors();

    expect(BudgetItem::query()->pluck('is_mandatory', 'category')->all())->toEqual(['gaji' => true, 'lainnya' => false]);
});

test('a whole year view shows the template without comparing', function () {
    BudgetItem::factory()->create();

    $this->actingAs($this->admin)
        ->get(route('finance.operasional', ['month' => 0]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('budget.items.0.actual', null)
            ->where('budget.items.0.status', null)
            ->has('budget.unbudgeted', 0));
});

test('budget lines can be added, changed and removed, one per category', function () {
    $line = ['category' => 'listrik', 'amount' => 500000, 'direction' => 'max'];

    $this->actingAs($this->admin)->post(route('finance.budget-items.store'), $line)->assertSessionHasNoErrors();
    $this->actingAs($this->admin)->post(route('finance.budget-items.store'), $line)->assertSessionHasErrors('category');

    $item = BudgetItem::sole();

    $this->actingAs($this->admin)
        ->put(route('finance.budget-items.update', $item), [...$line, 'amount' => 700000, 'direction' => 'min'])
        ->assertSessionHasNoErrors();
    expect($item->refresh()->amount)->toBe(700000.0)->and($item->direction)->toBe('min');

    $this->actingAs($this->admin)->delete(route('finance.budget-items.destroy', $item))->assertRedirect();
    expect(BudgetItem::count())->toBe(0);
});

test('a user without expense access cannot change the budget', function () {
    $teknisi = User::factory()->create(['roles' => ['teknisi']]);

    $this->actingAs($teknisi)
        ->post(route('finance.budget-items.store'), ['category' => 'listrik', 'amount' => 1, 'direction' => 'max'])
        ->assertForbidden();
});

test('the template can be filled from what was really spent in one month', function () {
    BudgetItem::factory()->create(['category' => 'listrik', 'amount' => 100000, 'direction' => 'min', 'note' => 'PLN']);
    Expense::factory()->create(['spent_at' => '2026-07-03', 'category' => 'listrik', 'amount' => 250000]);
    Expense::factory()->create(['spent_at' => '2026-07-20', 'category' => 'listrik', 'amount' => 50000]);
    Expense::factory()->create(['spent_at' => '2026-07-10', 'category' => 'gaji', 'amount' => 2400000]);
    Expense::factory()->create(['spent_at' => '2026-07-11', 'category' => 'sewa', 'amount' => 700000]);
    Expense::factory()->create(['spent_at' => '2026-08-10', 'category' => 'gaji', 'amount' => 9000000]);

    $this->actingAs($this->admin)
        ->post(route('finance.budget-items.from-month'), ['year' => 2026, 'month' => 7, 'categories' => ['listrik', 'gaji']])
        ->assertSessionHasNoErrors();

    $items = BudgetItem::query()->get()->keyBy('category');

    expect($items)->toHaveCount(2)
        ->and($items['listrik']->amount)->toBe(300000.0)
        ->and($items['listrik']->direction)->toBe('min')
        ->and($items['listrik']->note)->toBe('PLN')
        ->and($items['gaji']->amount)->toBe(2400000.0)
        ->and($items['gaji']->direction)->toBe('max');
});

test('per-client costs and an empty choice cannot fill the template', function () {
    $this->actingAs($this->admin)
        ->post(route('finance.budget-items.from-month'), ['year' => 2026, 'month' => 7, 'categories' => ['modem']])
        ->assertSessionHasErrors('categories.0');

    $this->actingAs($this->admin)
        ->post(route('finance.budget-items.from-month'), ['year' => 2026, 'month' => 7, 'categories' => []])
        ->assertSessionHasErrors('categories');

    expect(BudgetItem::count())->toBe(0);
});
