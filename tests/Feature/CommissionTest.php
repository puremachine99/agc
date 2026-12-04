<?php

use App\Models\Client;
use App\Models\Commission;
use App\Models\Invoice;
use App\Models\Package;
use App\Models\Sales;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

function createCommissionTestClient(Sales $sales): Client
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

test('guests cannot access commission history', function () {
    $this->get(route('sales.commissions'))->assertRedirect(route('login'));
});

test('commission history renders empty when nothing has been generated yet', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('sales.commissions'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('sales/Commissions')
            ->has('commissions.data', 0),
        );
});

test('commission history lists existing commissions with sales and client', function () {
    $sales = Sales::factory()->create();
    $client = createCommissionTestClient($sales);

    Commission::create([
        'sales_id' => $sales->id,
        'client_id' => $client->id,
        'type' => 'first_join',
        'amount' => 50000,
        'status' => 'pending',
    ]);

    $this->actingAs(User::factory()->create())
        ->get(route('sales.commissions'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('sales/Commissions')
            ->has('commissions.data', 1)
            ->where('commissions.data.0.status', 'pending')
            ->where('commissions.data.0.sales.name', $sales->name),
        );
});

test('a sales user only sees their own commissions, not other sales\'s', function () {
    $ownUser = User::factory()->create(['roles' => ['sales']]);
    $ownSales = Sales::factory()->create(['user_id' => $ownUser->id]);
    $ownClient = createCommissionTestClient($ownSales);

    Commission::create([
        'sales_id' => $ownSales->id,
        'client_id' => $ownClient->id,
        'type' => 'first_join',
        'amount' => 50000,
        'status' => 'paid',
    ]);

    $otherSales = Sales::factory()->create();
    $otherClient = createCommissionTestClient($otherSales);
    Commission::create([
        'sales_id' => $otherSales->id,
        'client_id' => $otherClient->id,
        'type' => 'first_join',
        'amount' => 90000,
        'status' => 'paid',
    ]);

    $this->actingAs($ownUser)
        ->get(route('sales.commissions'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('sales/Commissions')
            ->has('commissions.data', 1)
            ->where('commissions.data.0.sales.name', $ownSales->name)
        );
});

test('commission history renders the earnings dashboard fields', function () {
    $sales = Sales::factory()->create();
    $client = createCommissionTestClient($sales);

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

    $this->actingAs(User::factory()->create())
        ->get(route('sales.commissions'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('sales/Commissions')
            ->has('monthlyTrend', 6)
            ->where('monthlyTrend.5.paid', 15000)
            ->where('monthlyTrend.5.pending', 50000)
            ->where('typeBreakdown.first_join', 50000)
            ->where('typeBreakdown.monthly', 15000)
            ->has('potentialThisMonth')
            ->has('leaderboard')
        );
});

test('an admin sees a company-wide leaderboard, a sales user does not', function () {
    $sales = Sales::factory()->create();
    $client = createCommissionTestClient($sales);
    Commission::create([
        'sales_id' => $sales->id,
        'client_id' => $client->id,
        'type' => 'monthly',
        'amount' => 15000,
        'status' => 'paid',
    ]);

    $this->actingAs(User::factory()->create(['roles' => ['admin']]))
        ->get(route('sales.commissions'))
        ->assertInertia(fn (Assert $page) => $page
            ->has('leaderboard', 1)
            ->where('leaderboard.0.name', $sales->name)
            ->where('leaderboard.0.total', 15000)
        );

    $salesUser = User::factory()->create(['roles' => ['sales']]);
    Sales::factory()->create(['user_id' => $salesUser->id]);

    $this->actingAs($salesUser)
        ->get(route('sales.commissions'))
        ->assertInertia(fn (Assert $page) => $page->where('leaderboard', null));
});

test('an admin can mark a pending commission as paid', function () {
    $sales = Sales::factory()->create();
    $client = createCommissionTestClient($sales);
    $commission = Commission::create([
        'sales_id' => $sales->id,
        'client_id' => $client->id,
        'type' => 'monthly',
        'amount' => 15000,
        'status' => 'pending',
    ]);

    $this->actingAs(User::factory()->create(['roles' => ['admin']]))
        ->patch(route('sales.commissions.mark-paid', $commission))
        ->assertRedirect();

    expect($commission->fresh()->status)->toBe('paid')
        ->and($commission->fresh()->paid_at)->not->toBeNull();
});

test('a non-admin cannot mark a commission as paid', function () {
    $sales = Sales::factory()->create();
    $client = createCommissionTestClient($sales);
    $commission = Commission::create([
        'sales_id' => $sales->id,
        'client_id' => $client->id,
        'type' => 'monthly',
        'amount' => 15000,
        'status' => 'pending',
    ]);

    $this->actingAs(User::factory()->create(['roles' => ['sales']]))
        ->patch(route('sales.commissions.mark-paid', $commission))
        ->assertForbidden();

    expect($commission->fresh()->status)->toBe('pending');
});

test('a kepala also sees their referrals\' own commissions, not just their own', function () {
    $kepalaUser = User::factory()->create(['roles' => ['sales']]);
    $kepala = Sales::factory()->create(['user_id' => $kepalaUser->id]);
    $referral = Sales::factory()->referralOf($kepala)->create();
    $referralClient = createCommissionTestClient($referral);

    Commission::create([
        'sales_id' => $referral->id,
        'client_id' => $referralClient->id,
        'type' => 'first_join',
        'amount' => 50000,
        'status' => 'pending',
    ]);

    $unrelatedSales = Sales::factory()->create();
    $unrelatedClient = createCommissionTestClient($unrelatedSales);
    Commission::create([
        'sales_id' => $unrelatedSales->id,
        'client_id' => $unrelatedClient->id,
        'type' => 'first_join',
        'amount' => 90000,
        'status' => 'paid',
    ]);

    $this->actingAs($kepalaUser)
        ->get(route('sales.commissions'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('sales/Commissions')
            ->has('commissions.data', 1)
            ->where('commissions.data.0.sales.name', $referral->name)
            ->has('teamBreakdown', 1)
            ->where('teamBreakdown.0.name', $referral->name)
            ->where('teamBreakdown.0.total', 50000)
            ->where('viewerSalesId', $kepala->id),
        );
});

test('a sales user sees their own setoran for this month, an admin does not', function () {
    $salesUser = User::factory()->create(['roles' => ['sales']]);
    $sales = Sales::factory()->create(['user_id' => $salesUser->id]);
    $client = createCommissionTestClient($sales);

    Invoice::create([
        'client_id' => $client->id,
        'period_month' => now()->month,
        'period_year' => now()->year,
        'amount' => 100000,
        'status' => 'paid',
        'due_date' => now(),
        'paid_at' => now(),
    ]);

    Commission::create([
        'sales_id' => $sales->id,
        'client_id' => $client->id,
        'type' => 'monthly',
        'amount' => 15000,
        'status' => 'paid',
    ]);

    $this->actingAs($salesUser)
        ->get(route('sales.commissions'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('setoranThisMonth.revenue', 100000)
            ->where('setoranThisMonth.commission', 15000)
            ->where('setoranThisMonth.setoran', 85000)
        );

    $this->actingAs(User::factory()->create(['roles' => ['admin']]))
        ->get(route('sales.commissions'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('setoranThisMonth', null)
        );
});

test('a referral (non-kepala) does not get a team breakdown', function () {
    $kepala = Sales::factory()->create();
    $referralUser = User::factory()->create(['roles' => ['sales']]);
    Sales::factory()->referralOf($kepala)->create(['user_id' => $referralUser->id]);

    $this->actingAs($referralUser)
        ->get(route('sales.commissions'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('teamBreakdown', null),
        );
});

test('a referral commission includes which downline sales actually closed the client', function () {
    $kepalaUser = User::factory()->create(['roles' => ['sales']]);
    $kepala = Sales::factory()->create(['user_id' => $kepalaUser->id]);
    $referral = Sales::factory()->referralOf($kepala)->create();
    $client = createCommissionTestClient($referral);

    Commission::create([
        'sales_id' => $kepala->id,
        'client_id' => $client->id,
        'type' => 'first_join',
        'amount' => 20000,
        'status' => 'pending',
    ]);

    $this->actingAs($kepalaUser)
        ->get(route('sales.commissions'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('sales/Commissions')
            ->has('commissions.data', 1)
            ->where('commissions.data.0.sales.name', $kepala->name)
            ->where('commissions.data.0.client.sales.name', $referral->name)
        );
});

test('the commission list is paginated, filterable and searchable on the server', function () {
    $sales = Sales::factory()->create(['name' => 'Budi']);
    $other = Sales::factory()->create(['name' => 'Sari']);
    $package = Package::create(['name' => 'Paket Komisi', 'price' => 100000, 'is_active' => true]);

    $make = function (Sales $owner, string $name, string $status, string $date, float $amount) use ($package): void {
        $client = Client::create([
            'sales_id' => $owner->id, 'package_id' => $package->id, 'name' => $name,
            'status' => 'active', 'billing_due_day' => 10, 'joined_at' => '2026-01-01',
        ]);

        $commission = Commission::create([
            'sales_id' => $owner->id, 'client_id' => $client->id, 'type' => 'monthly',
            'amount' => $amount, 'status' => $status,
        ]);
        $commission->forceFill(['created_at' => $date, 'updated_at' => $date])->save();
    };

    $make($sales, 'Ani', 'pending', '2026-11-05', 10000);
    $make($sales, 'Anto', 'paid', '2026-11-20', 20000);
    $make($sales, 'Ayu', 'pending', '2026-10-15', 30000);
    $make($other, 'Rina', 'pending', '2026-11-08', 40000);

    $admin = User::factory()->create(['roles' => ['admin']]);

    // Page 1 of 2 holds the newest rows; month totals cover the whole month, not just the page.
    $this->actingAs($admin)
        ->get(route('sales.commissions', ['per_page' => 10]))
        ->assertInertia(fn ($page) => $page
            ->has('commissions.data', 4)
            ->where('commissions.total', 4)
            ->where('pendingTotal', 80000)
            ->where('commissions.data.0.month_key', '2026-11')
            ->where('monthTotals.2026-11.paid', 20000)
            ->where('monthTotals.2026-11.pending', 50000)
            ->where('monthTotals.2026-10.pending', 30000));

    $count = fn (array $query) => $this->actingAs($admin)->get(route('sales.commissions', $query))->viewData('page')['props']['commissions']['total'];

    expect($count(['status' => 'paid']))->toBe(1)
        ->and($count(['status' => 'pending']))->toBe(3)
        ->and($count(['search' => 'an']))->toBe(2)
        ->and($count(['search' => 'sari']))->toBe(1)
        ->and($count(['status' => 'pending', 'search' => 'budi']))->toBe(2)
        ->and($count(['status' => 'bogus', 'per_page' => 9999]))->toBe(4);
});

test('the commission list filters by sales, type, month and data source, with totals over every match', function () {
    $budi = Sales::factory()->create(['name' => 'Budi']);
    $sari = Sales::factory()->create(['name' => 'Sari']);
    $client = createCommissionTestClient($budi);

    $make = function (Sales $owner, string $type, string $status, string $date, float $amount, bool $isHistory = false) use ($client): void {
        $commission = Commission::create([
            'sales_id' => $owner->id, 'client_id' => $client->id, 'type' => $type,
            'amount' => $amount, 'status' => $status, 'is_history' => $isHistory,
        ]);
        $commission->forceFill(['created_at' => $date, 'updated_at' => $date])->save();
    };

    $make($budi, 'first_join', 'pending', '2026-09-27', 50000, isHistory: true);
    $make($budi, 'monthly', 'pending', '2026-09-27', 8000, isHistory: true);
    $make($budi, 'monthly', 'paid', '2026-10-02', 8000);
    $make($sari, 'monthly', 'pending', '2026-10-05', 10000);

    $admin = User::factory()->create(['roles' => ['admin']]);
    $props = fn (array $query) => $this->actingAs($admin)->get(route('sales.commissions', $query))->viewData('page')['props'];

    expect($props(['sales_id' => $budi->id])['filteredTotals'])->toBe(['count' => 3, 'paid' => 8000.0, 'pending' => 58000.0])
        ->and($props(['type' => 'monthly'])['commissions']['total'])->toBe(2)
        ->and($props(['month' => '2026-09'])['filteredTotals'])->toBe(['count' => 2, 'paid' => 0.0, 'pending' => 58000.0])
        ->and($props(['history' => 'history'])['commissions']['total'])->toBe(2)
        ->and($props(['history' => 'live', 'status' => 'pending'])['commissions']['total'])->toBe(1)
        ->and($props(['month' => '2026-13', 'type' => 'bogus'])['commissions']['total'])->toBe(4);

    $props = $props([]);

    expect(collect($props['salesOptions'])->pluck('name')->all())->toBe(['Budi', 'Sari'])
        ->and($props['monthOptions'])->toContain('2026-09', '2026-10');
});

test('a sales user cannot filter to another sales outside their team', function () {
    $user = User::factory()->create(['roles' => ['sales']]);
    $own = Sales::factory()->create(['user_id' => $user->id]);
    $other = Sales::factory()->create();

    Commission::create(['sales_id' => $own->id, 'client_id' => createCommissionTestClient($own)->id, 'type' => 'monthly', 'amount' => 8000, 'status' => 'pending']);
    Commission::create(['sales_id' => $other->id, 'client_id' => createCommissionTestClient($other)->id, 'type' => 'monthly', 'amount' => 9000, 'status' => 'pending']);

    $this->actingAs($user)
        ->get(route('sales.commissions', ['sales_id' => $other->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('filters.sales_id', null)
            ->where('salesOptions', null)
            ->where('commissions.total', 1)
            ->where('commissions.data.0.sales.id', $own->id));
});

test('an admin can mark several pending commissions as paid at once', function () {
    $sales = Sales::factory()->create();
    $client = createCommissionTestClient($sales);
    $make = fn (string $status) => Commission::create([
        'sales_id' => $sales->id, 'client_id' => $client->id, 'type' => 'monthly', 'amount' => 8000, 'status' => $status,
    ]);

    $first = $make('pending');
    $second = $make('pending');
    $untouched = $make('pending');

    $this->actingAs(User::factory()->create(['roles' => ['admin']]))
        ->patch(route('sales.commissions.mark-many-paid'), ['commission_ids' => [$first->id, $second->id]])
        ->assertRedirect();

    expect($first->fresh()->status)->toBe('paid')
        ->and($second->fresh()->paid_at)->not->toBeNull()
        ->and($untouched->fresh()->status)->toBe('pending');
});

test('a non-admin cannot bulk mark commissions as paid', function () {
    $sales = Sales::factory()->create();
    $commission = Commission::create([
        'sales_id' => $sales->id, 'client_id' => createCommissionTestClient($sales)->id, 'type' => 'monthly', 'amount' => 8000, 'status' => 'pending',
    ]);

    $this->actingAs(User::factory()->create(['roles' => ['sales']]))
        ->patch(route('sales.commissions.mark-many-paid'), ['commission_ids' => [$commission->id]])
        ->assertForbidden();

    expect($commission->fresh()->status)->toBe('pending');
});

test('the type filter separates first join only, monthly only, and first join paired with monthly', function () {
    $budi = Sales::factory()->create();
    $paired = createCommissionTestClient($budi);
    $alone = createCommissionTestClient($budi);

    $make = function (Client $client, string $type, string $date) use ($budi): void {
        $commission = Commission::create([
            'sales_id' => $budi->id, 'client_id' => $client->id, 'type' => $type, 'amount' => 1000, 'status' => 'pending',
        ]);
        $commission->forceFill(['created_at' => $date, 'updated_at' => $date])->save();
    };

    // First payment earning both, then a later monthly.
    $make($paired, 'first_join', '2026-09-27');
    $make($paired, 'monthly', '2026-09-27');
    $make($paired, 'monthly', '2026-10-27');
    // A "monthly from second payment" deal: the first join stands alone.
    $make($alone, 'first_join', '2026-09-10');

    $admin = User::factory()->create(['roles' => ['admin']]);
    $total = fn (string $type) => $this->actingAs($admin)->get(route('sales.commissions', ['type' => $type]))->viewData('page')['props']['commissions']['total'];

    expect($total('first_join_monthly'))->toBe(2)
        ->and($total('first_join'))->toBe(1)
        ->and($total('monthly'))->toBe(1);
});

test('the commission page still loads when a sales has no commission rule set up', function () {
    $sales = Sales::factory()->create();
    $client = createCommissionTestClient($sales);
    Invoice::create([
        'client_id' => $client->id, 'period_month' => now()->month, 'period_year' => now()->year,
        'amount' => 100000, 'status' => 'unpaid', 'due_date' => now(),
    ]);

    $this->actingAs(User::factory()->create(['roles' => ['admin']]))
        ->get(route('sales.commissions'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('potentialThisMonth', 0));
});

test('a kepala\'s potential this month includes what\'s left of their rate on referrals\' clients', function () {
    $kepalaUser = User::factory()->create(['roles' => ['sales']]);
    $kepala = Sales::factory()->create(['user_id' => $kepalaUser->id]);
    $kepala->commissionRules()->create(['type' => 'self', 'first_join_amount' => 100000, 'monthly_amount' => 15000]);
    $referral = Sales::factory()->referralOf($kepala)->create();
    $referral->commissionRules()->create(['type' => 'self', 'first_join_amount' => 50000, 'monthly_amount' => 10000, 'monthly_from_second_payment' => true]);

    $client = createCommissionTestClient($referral);
    $paid = Invoice::create([
        'client_id' => $client->id, 'period_month' => now()->subMonth()->month, 'period_year' => now()->subMonth()->year,
        'amount' => 100000, 'status' => 'paid', 'due_date' => now()->subMonth(), 'paid_at' => now()->subMonth(),
    ]);
    Invoice::create([
        'client_id' => $client->id, 'period_month' => now()->month, 'period_year' => now()->year,
        'amount' => 100000, 'status' => 'unpaid', 'due_date' => now(),
    ]);

    // Not the client's first invoice: 15.000 - 10.000.
    $this->actingAs($kepalaUser)
        ->get(route('sales.commissions'))
        ->assertInertia(fn (Assert $page) => $page->where('potentialThisMonth', 5000));

    // As the client's first invoice the referral gets no monthly yet, so the kepala keeps all 15.000.
    $paid->delete();

    $this->actingAs($kepalaUser)
        ->get(route('sales.commissions'))
        ->assertInertia(fn (Assert $page) => $page->where('potentialThisMonth', 15000));
});

test('an admin can open the full detail of a client in the commission list', function () {
    $sales = Sales::factory()->create();
    $client = createCommissionTestClient($sales);
    $client->update(['phone' => '08123', 'router_ip' => '10.0.0.9', 'modem_sn' => 'SN-1']);

    $invoice = Invoice::create([
        'client_id' => $client->id,
        'period_month' => 3,
        'period_year' => 2026,
        'amount' => 100000,
        'status' => 'paid',
        'due_date' => now(),
        'paid_at' => now(),
    ]);
    Commission::create([
        'sales_id' => $sales->id,
        'client_id' => $client->id,
        'invoice_id' => $invoice->id,
        'type' => 'monthly',
        'amount' => 10000,
        'status' => 'pending',
    ]);

    $this->actingAs(User::factory()->create())
        ->getJson(route('sales.commissions.client', $client))
        ->assertOk()
        ->assertJsonPath('client.name', 'Client Test')
        ->assertJsonPath('client.phone', '08123')
        ->assertJsonPath('client.router_ip', '10.0.0.9')
        ->assertJsonPath('client.sales.name', $sales->name)
        ->assertJsonPath('client.package.name', 'Paket Test')
        ->assertJsonPath('client.invoices.0.id', $invoice->id)
        ->assertJsonPath('client.commissions.0.amount', 10000)
        ->assertJsonMissingPath('client.password');
});

test('a sales user cannot open the detail of a client their team earns nothing from', function () {
    $ownUser = User::factory()->create(['roles' => ['sales']]);
    Sales::factory()->create(['user_id' => $ownUser->id]);

    $otherClient = createCommissionTestClient(Sales::factory()->create());

    $this->actingAs($ownUser)
        ->getJson(route('sales.commissions.client', $otherClient))
        ->assertForbidden();
});

test('a sales user can open the detail of their own client', function () {
    $ownUser = User::factory()->create(['roles' => ['sales']]);
    $ownSales = Sales::factory()->create(['user_id' => $ownUser->id]);
    $client = createCommissionTestClient($ownSales);

    $this->actingAs($ownUser)
        ->getJson(route('sales.commissions.client', $client))
        ->assertOk()
        ->assertJsonPath('client.id', $client->id);
});

test('the type and sales breakdowns follow the other filters, so they can be clicked to narrow the list', function () {
    $ani = Sales::factory()->create(['name' => 'Ani']);
    $budi = Sales::factory()->create(['name' => 'Budi']);
    $client = createCommissionTestClient($ani);

    $commission = fn (Sales $sales, string $type, int $amount, string $status) => Commission::create([
        'sales_id' => $sales->id,
        'client_id' => $client->id,
        'type' => $type,
        'amount' => $amount,
        'status' => $status,
    ]);

    $commission($ani, 'first_join', 100000, 'pending');
    $commission($ani, 'monthly', 10000, 'paid');
    $commission($budi, 'monthly', 5000, 'pending');

    $this->actingAs(User::factory()->create())
        ->get(route('sales.commissions', ['sales_id' => (string) $ani->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->has('commissions.data', 2)
            // Ani only: the type split follows the sales pick.
            ->where('typeBreakdown.first_join', 100000)
            ->where('typeBreakdown.monthly', 10000)
            ->where('typeBreakdown.first_join_pending', 100000)
            // The sales split ignores the sales pick, so Budi stays clickable.
            ->has('salesBreakdown', 2)
            ->where('salesBreakdown.0.name', 'Ani')
            ->where('salesBreakdown.0.pending', 100000)
            ->where('salesBreakdown.1.name', 'Budi')
            ->has('monthlyTrend.5.period'));
});
