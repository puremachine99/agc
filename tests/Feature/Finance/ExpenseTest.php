<?php

use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(fn () => Carbon::setTestNow('2026-08-20'));

function financeAdmin(): User
{
    return User::factory()->create(['roles' => ['admin']]);
}

test('the operasional page lists the selected month expenses with category totals', function () {
    Expense::factory()->create(['spent_at' => '2026-08-05', 'category' => 'bandwidth', 'amount' => 2000000]);
    Expense::factory()->create(['spent_at' => '2026-08-10', 'category' => 'listrik', 'amount' => 500000]);
    Expense::factory()->create(['spent_at' => '2026-08-12', 'category' => 'bandwidth', 'amount' => 1000000]);
    Expense::factory()->create(['spent_at' => '2026-07-30', 'category' => 'gaji', 'amount' => 3000000]);

    $this->actingAs(financeAdmin())
        ->get(route('finance.operasional'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('finance/Operasional')
            ->where('selectedYear', 2026)
            ->where('selectedMonth', 8)
            ->has('expenses', 3)
            ->has('categoryTotals', 2)
            ->where('categoryTotals.0.category', 'bandwidth')
            ->where('categoryTotals.0.total', 3000000)
            ->where('categoryTotals.1.category', 'listrik'),
        );
});

test('an admin can record an expense with a receipt', function () {
    Storage::fake('google');
    $admin = financeAdmin();

    $this->actingAs($admin)
        ->post(route('finance.expenses.store'), [
            'spent_at' => '2026-07-15',
            'category' => 'perangkat',
            'amount' => 750000,
            'description' => 'Beli ODP 8 port',
            'receipt' => UploadedFile::fake()->image('nota.jpg'),
        ])
        ->assertRedirect(route('finance.operasional', ['year' => 2026, 'month' => 7]));

    $expense = Expense::query()->sole();

    expect($expense->category)->toBe('perangkat')
        ->and($expense->amount)->toBe(750000.0)
        ->and($expense->created_by)->toBe($admin->id)
        ->and($expense->receipt_link)->not->toBeNull();

    expect(Storage::disk('google')->allFiles('expenses'))->toHaveCount(1);
});

test('an expense can be recorded under a category the admin added', function () {
    ExpenseCategory::create(['key' => 'pajak', 'name' => 'Pajak', 'group' => 'fixed', 'is_active' => true]);

    $this->actingAs(financeAdmin())
        ->post(route('finance.expenses.store'), [
            'spent_at' => '2026-12-25',
            'category' => 'pajak',
            'amount' => 960000,
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('finance.operasional', ['year' => 2026, 'month' => 12]));

    expect(Expense::query()->sole()->category)->toBe('pajak');
});

test('an expense requires a valid date, category and amount', function () {
    $this->actingAs(financeAdmin())
        ->post(route('finance.expenses.store'), [
            'spent_at' => 'bukan-tanggal',
            'category' => 'jajan',
            'amount' => 0,
        ])
        ->assertSessionHasErrors(['spent_at', 'category', 'amount']);

    expect(Expense::query()->count())->toBe(0);
});

test('an admin can update an expense and remove its receipt', function () {
    $expense = Expense::factory()->create([
        'spent_at' => '2026-08-05',
        'category' => 'listrik',
        'amount' => 500000,
        'receipt_link' => 'https://example.test/nota.jpg',
    ]);

    $this->actingAs(financeAdmin())
        ->put(route('finance.expenses.update', $expense), [
            'spent_at' => '2026-08-06',
            'category' => 'listrik',
            'amount' => 650000,
            'remove_receipt' => '1',
        ])
        ->assertRedirect(route('finance.operasional', ['year' => 2026, 'month' => 8]));

    $expense->refresh();

    expect($expense->amount)->toBe(650000.0)
        ->and($expense->spent_at->toDateString())->toBe('2026-08-06')
        ->and($expense->receipt_link)->toBeNull();
});

test('updating an expense without a new receipt keeps the existing one', function () {
    $expense = Expense::factory()->create(['receipt_link' => 'https://example.test/nota.jpg']);

    $this->actingAs(financeAdmin())
        ->put(route('finance.expenses.update', $expense), [
            'spent_at' => '2026-08-06',
            'category' => 'sewa',
            'amount' => 100000,
        ]);

    expect($expense->fresh()->receipt_link)->toBe('https://example.test/nota.jpg');
});

test('an admin can delete an expense', function () {
    $expense = Expense::factory()->create(['spent_at' => '2026-08-05']);

    $this->actingAs(financeAdmin())
        ->delete(route('finance.expenses.destroy', $expense))
        ->assertRedirect(route('finance.operasional', ['year' => 2026, 'month' => 8]));

    expect(Expense::query()->count())->toBe(0);
});

test('non-admin roles cannot reach finance expenses', function () {
    $expense = Expense::factory()->create();
    $user = User::factory()->create(['roles' => ['sales', 'teknisi', 'collector']]);

    $this->actingAs($user)->get(route('finance.operasional'))->assertForbidden();
    $this->actingAs($user)->post(route('finance.expenses.store'), [
        'spent_at' => '2026-08-01',
        'category' => 'lainnya',
        'amount' => 1000,
    ])->assertForbidden();
    $this->actingAs($user)->delete(route('finance.expenses.destroy', $expense))->assertForbidden();

    expect(Expense::query()->count())->toBe(1);
});

test('an expense date is sent to the page as the plain calendar day, never shifted by the time zone', function (string $day) {
    $expense = Expense::factory()->create(['spent_at' => $day]);

    expect($expense->fresh()->toArray()['spent_at'])->toBe($day);
})->with(['2026-12-01', '2026-12-31', '2027-01-01']);

test('the operasional page can list a whole year when month is 0', function () {
    foreach (['2026-01-10', '2026-11-05', '2025-12-31'] as $date) {
        Expense::factory()->create(['spent_at' => $date, 'category' => 'bandwidth', 'amount' => 1000]);
    }

    $this->actingAs(financeAdmin())
        ->get(route('finance.operasional', ['year' => 2026, 'month' => 0]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('selectedMonth', 0)
            ->has('expenses', 2));
});
