<?php

use App\Models\Sales;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

// Both endpoints sit behind password confirmation; these tests cover the
// business rules, so the password is treated as freshly confirmed.
beforeEach(fn () => $this->withSession(['auth.password_confirmed_at' => time()]));

test('guests cannot access commission rules index', function () {
    $this->get(route('sales.commission-rules'))->assertRedirect(route('login'));
});

test('commission rules index renders with sales and their rules', function () {
    $sales = Sales::factory()->create();
    $sales->commissionRules()->create([
        'type' => 'self',
        'first_join_amount' => 50000,
        'monthly_amount' => 10000,
    ]);

    $this->actingAs(User::factory()->create())
        ->get(route('sales.commission-rules'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('sales/CommissionRules')
            ->has('sales', 1)
            ->has('sales.0.commission_rules', 1),
        );
});

test('a referral\'s rate is saved as their self rule, with no separate kepala rule', function () {
    $kepala = Sales::factory()->create();
    $kepala->commissionRules()->create(['type' => 'self', 'first_join_amount' => 100000, 'monthly_amount' => 15000]);
    $sales = Sales::factory()->referralOf($kepala)->create();

    $this->actingAs(User::factory()->create())
        ->put(route('sales.commission-rules.upsert', $sales), [
            'self_first_join_amount' => 50000,
            'self_monthly_amount' => 10000,
            'self_monthly_from_second_payment' => '1',
        ])
        ->assertRedirect(route('sales.commission-rules'));

    $rule = $sales->commissionRules()->sole();

    expect($rule->type)->toBe('self')
        ->and($rule->first_join_amount)->toBe(50000.0)
        ->and($rule->monthly_amount)->toBe(10000.0)
        ->and($rule->monthly_from_second_payment)->toBeTrue();
});

test('the "monthly from the second payment" option defaults to off', function () {
    $sales = Sales::factory()->create();

    $this->actingAs(User::factory()->create())
        ->put(route('sales.commission-rules.upsert', $sales), [
            'self_first_join_amount' => 100000,
            'self_monthly_amount' => 5000,
        ])
        ->assertRedirect(route('sales.commission-rules'));

    expect($sales->commissionRules()->sole()->monthly_from_second_payment)->toBeFalse();
});

test('a referral\'s rate cannot exceed their kepala\'s own, but may equal it', function () {
    $kepala = Sales::factory()->create();
    $kepala->commissionRules()->create(['type' => 'self', 'first_join_amount' => 100000, 'monthly_amount' => 15000]);
    $referral = Sales::factory()->referralOf($kepala)->create();

    $this->actingAs($admin = User::factory()->create())
        ->put(route('sales.commission-rules.upsert', $referral), [
            'self_first_join_amount' => 100001,
            'self_monthly_amount' => 15001,
        ])
        ->assertSessionHasErrors(['self_first_join_amount', 'self_monthly_amount']);

    expect($referral->commissionRules()->exists())->toBeFalse();

    $this->actingAs($admin)
        ->put(route('sales.commission-rules.upsert', $referral), [
            'self_first_join_amount' => 100000,
            'self_monthly_amount' => 15000,
        ])
        ->assertSessionHasNoErrors();

    expect($referral->commissionRules()->sole()->monthly_amount)->toBe(15000.0);
});

test('a sales without a kepala has no cap on their rate', function () {
    $sales = Sales::factory()->create();

    $this->actingAs(User::factory()->create())
        ->put(route('sales.commission-rules.upsert', $sales), [
            'self_first_join_amount' => 500000,
            'self_monthly_amount' => 50000,
        ])
        ->assertSessionHasNoErrors();

    expect($sales->commissionRules()->sole()->first_join_amount)->toBe(500000.0);
});

test('a sales user only sees their own commission rule, not other sales\'', function () {
    $ownUser = User::factory()->create(['roles' => ['sales']]);
    $ownSales = Sales::factory()->create(['user_id' => $ownUser->id]);
    Sales::factory()->create();

    $this->actingAs($ownUser)
        ->get(route('sales.commission-rules'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('sales/CommissionRules')
            ->has('sales', 1)
            ->where('sales.0.id', $ownSales->id),
        );
});

test('a sales user cannot upsert another sales\' commission rule', function () {
    $ownUser = User::factory()->create(['roles' => ['sales']]);
    Sales::factory()->create(['user_id' => $ownUser->id]);
    $otherSales = Sales::factory()->create();

    $this->actingAs($ownUser)
        ->put(route('sales.commission-rules.upsert', $otherSales), [
            'self_first_join_amount' => 50000,
            'self_monthly_amount' => 10000,
        ])
        ->assertForbidden();

    expect($otherSales->commissionRules()->count())->toBe(0);
});

test('a kepala sets their own referral\'s rate, capped at their own', function () {
    $ownUser = User::factory()->create(['roles' => ['sales']]);
    $kepala = Sales::factory()->create(['user_id' => $ownUser->id]);
    $kepala->commissionRules()->create(['type' => 'self', 'first_join_amount' => 100000, 'monthly_amount' => 15000]);
    $referral = Sales::factory()->referralOf($kepala)->create();

    $this->actingAs($ownUser)
        ->put(route('sales.commission-rules.upsert', $referral), [
            'self_first_join_amount' => 50000,
            'self_monthly_amount' => 20000,
        ])
        ->assertSessionHasErrors('self_monthly_amount');

    $this->actingAs($ownUser)
        ->put(route('sales.commission-rules.upsert', $referral), [
            'self_first_join_amount' => 50000,
            'self_monthly_amount' => 10000,
        ])
        ->assertRedirect(route('sales.commission-rules'));

    $rule = $referral->commissionRules()->sole();

    expect($rule->first_join_amount)->toBe(50000.0)
        ->and($rule->monthly_amount)->toBe(10000.0);
});

test('a kepala sees their referrals on the rules page and only those can be edited by them', function () {
    $ownUser = User::factory()->create(['roles' => ['sales']]);
    $kepala = Sales::factory()->create(['user_id' => $ownUser->id]);
    Sales::factory()->referralOf($kepala)->create();
    Sales::factory()->create();

    $this->actingAs($ownUser)
        ->get(route('sales.commission-rules'))
        ->assertInertia(fn (Assert $page) => $page
            ->has('sales', 2)
            ->where('ownSalesId', $kepala->id));

    $this->actingAs($ownUser)
        ->put(route('sales.commission-rules.upsert', $kepala), [
            'self_first_join_amount' => 200000,
            'self_monthly_amount' => 30000,
        ])
        ->assertForbidden();
});

test('a sales user cannot change their own already-set self commission rule', function () {
    $ownUser = User::factory()->create(['roles' => ['sales']]);
    $ownSales = Sales::factory()->create(['user_id' => $ownUser->id]);
    $ownSales->commissionRules()->create([
        'type' => 'self',
        'first_join_amount' => 30000,
        'monthly_amount' => 8000,
    ]);

    $this->actingAs($ownUser)
        ->put(route('sales.commission-rules.upsert', $ownSales), [
            'self_first_join_amount' => 999999,
            'self_monthly_amount' => 999999,
        ])
        ->assertForbidden();

    $selfRule = $ownSales->commissionRules()->where('type', 'self')->sole();

    expect($selfRule->first_join_amount)->toBe(30000.0)
        ->and($selfRule->monthly_amount)->toBe(8000.0);
});

test('resubmitting commission rules updates the existing rows instead of duplicating', function () {
    $sales = Sales::factory()->create();

    $payload = [
        'self_first_join_amount' => 50000,
        'self_monthly_amount' => 10000,
    ];

    $this->actingAs($user = User::factory()->create())
        ->put(route('sales.commission-rules.upsert', $sales), $payload);

    $this->actingAs($user)
        ->put(route('sales.commission-rules.upsert', $sales), [
            ...$payload,
            'self_first_join_amount' => 75000,
        ]);

    expect($sales->commissionRules()->count())->toBe(1);
    expect($sales->commissionRules()->where('type', 'self')->value('first_join_amount'))->toBe(75000.0);
});

test('saving commission rules requires a recently confirmed password', function () {
    $sales = Sales::factory()->create();

    $this->withSession(['auth.password_confirmed_at' => null])
        ->actingAs(User::factory()->create(['roles' => ['admin']]))
        ->put(route('sales.commission-rules.upsert', $sales), [
            'self_first_join_amount' => 50000,
            'self_monthly_amount' => 5000,
        ])
        ->assertRedirect(route('password.confirm'));

    expect($sales->commissionRules()->count())->toBe(0);
});
