<?php

use App\Models\BandwidthSource;
use App\Models\Client;
use App\Models\Expense;
use App\Models\Material;
use App\Models\Package;
use App\Models\Sales;
use App\Models\User;
use App\Services\ClientInvestmentService;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();
    Carbon::setTestNow('2026-12-03');
    $this->admin = User::factory()->create(['roles' => ['admin']]);
});

function investmentPackage(array $attributes): Package
{
    return Package::create([
        'name' => 'Paket '.fake()->unique()->word(),
        'speed_mbps' => 10,
        'is_active' => true,
        ...$attributes,
    ]);
}

function installedClient(Package $package, string $joinedAt = '2026-06-03', string $status = Client::STATUS_ACTIVE): Client
{
    return Client::create([
        'sales_id' => Sales::factory()->create()->id,
        'package_id' => $package->id,
        'name' => fake()->name(),
        'status' => $status,
        'joined_at' => $joinedAt,
    ]);
}

test('every installed client counts the standard materials, so 100 clients use 100 modems', function () {
    $package = investmentPackage(['price' => 150000]);
    Material::factory()->create(['name' => 'Modem', 'unit_cost' => 250000, 'quantity_per_client' => 1]);
    Material::factory()->create(['name' => 'Patchcord', 'unit_cost' => 10000, 'quantity_per_client' => 2]);
    Material::factory()->create(['name' => 'Tidak dipakai', 'unit_cost' => 999999, 'is_active' => false]);

    foreach (range(1, 3) as $number) {
        installedClient($package);
    }
    installedClient($package, status: Client::STATUS_PENDING_INSTALLATION);

    $this->actingAs($this->admin)
        ->get(route('finance.investasi'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('finance/Investasi')
            ->where('summary.clients', 3)
            ->where('summary.kit_cost', 270000)
            ->where('summary.total_investment', 810000)
            ->where('materials.0.name', 'Modem')
            ->where('materials.0.quantity_used', 3)
            ->where('materials.0.total_cost', 750000)
            ->where('clients.0.investment', 270000));
});

test('payback months are the capital divided by the monthly profit after the running-cost share', function () {
    $package = investmentPackage(['name' => 'Alpha', 'price' => 100000]);
    Material::factory()->create(['unit_cost' => 525000, 'quantity_per_client' => 1]);
    installedClient($package);
    installedClient($package);

    // 600.000 a month of fixed cost over the three full months before December.
    foreach (['2026-09-10', '2026-10-10', '2026-11-10'] as $date) {
        Expense::factory()->create(['spent_at' => $date, 'category' => 'bandwidth', 'amount' => 600000]);
    }
    // One-off per-client and current-month costs must not count as running cost.
    Expense::factory()->create(['spent_at' => '2026-12-01', 'category' => 'bandwidth', 'amount' => 5000000]);

    $this->actingAs($this->admin)
        ->get(route('finance.investasi'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('summary.overhead_per_client', 300000)
            ->where('clients.0.monthly_profit', -200000)
            ->where('clients.0.payback_months', null));

    $cheap = investmentPackage(['name' => 'Zeta', 'price' => 394000]);
    installedClient($cheap);

    // 3 clients now share 600.000: 200.000 each, so 394.000 - 200.000 = 194.000/month.
    $this->actingAs($this->admin)
        ->get(route('finance.investasi'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('summary.overhead_per_client', 200000)
            ->where('packages.1.monthly_profit', 194000)
            ->where('packages.1.payback_months', 2.7));
});

test('per-client expenses booked against a client add to only that client capital', function () {
    $package = investmentPackage(['price' => 200000]);
    Material::factory()->create(['unit_cost' => 100000, 'quantity_per_client' => 1]);
    $plain = installedClient($package);
    $extra = installedClient($package);

    Expense::factory()->create(['category' => 'perangkat_dipinjamkan', 'client_id' => $extra->id, 'amount' => 180000]);

    $rows = collect(app(ClientInvestmentService::class)->report()['clients'])->keyBy('id');

    expect($rows[$plain->id]['investment'])->toBe(100000.0)
        ->and($rows[$extra->id]['investment'])->toBe(280000.0);
});

test('a client is recovered once the months it has been running reach its payback', function () {
    $package = investmentPackage(['price' => 100000]);
    Material::factory()->create(['unit_cost' => 300000, 'quantity_per_client' => 1]);
    $old = installedClient($package, '2026-06-03');
    $new = installedClient($package, '2026-11-03');

    $rows = collect(app(ClientInvestmentService::class)->report()['clients'])->keyBy('id');

    expect($rows[$old->id]['payback_months'])->toBe(3.0)
        ->and($rows[$old->id]['months_active'])->toBe(6)
        ->and($rows[$old->id]['recovered'])->toBeTrue()
        ->and($rows[$new->id]['recovered'])->toBeFalse()
        ->and($rows[$new->id]['months_left'])->toBe(2.0);
});

test('each client shows how much it is above or below its capital', function () {
    $package = investmentPackage(['price' => 100000]);
    $free = investmentPackage(['price' => 0]);
    Material::factory()->create(['unit_cost' => 300000, 'quantity_per_client' => 1]);
    $old = installedClient($package, '2026-06-03');
    $new = installedClient($package, '2026-11-03');
    $even = installedClient($package, '2026-09-03');
    $gratis = installedClient($free, '2026-06-03');

    $rows = collect(app(ClientInvestmentService::class)->report()['clients'])->keyBy('id');

    expect($rows[$old->id]['balance'])->toBe(300000.0)
        ->and($rows[$new->id]['balance'])->toBe(-200000.0)
        ->and($rows[$even->id]['balance'])->toBe(0.0)
        ->and($rows[$even->id]['recovered'])->toBeTrue()
        ->and($rows[$gratis->id]['balance'])->toBe(-300000.0)
        ->and($rows[$gratis->id]['recovered'])->toBeFalse();
});

test('materials can be added, changed and removed by someone who may edit finance', function () {
    $this->actingAs($this->admin)
        ->post(route('finance.materials.store'), ['name' => 'Modem', 'unit_cost' => 250000, 'quantity_per_client' => 1, 'is_active' => true])
        ->assertSessionHasNoErrors();

    $material = Material::sole();

    $this->actingAs($this->admin)
        ->put(route('finance.materials.update', $material), ['name' => 'Modem ZTE', 'unit_cost' => 260000, 'quantity_per_client' => 1])
        ->assertSessionHasNoErrors();

    expect($material->fresh()->name)->toBe('Modem ZTE')->and($material->fresh()->unit_cost)->toBe(260000.0);

    $this->actingAs($this->admin)
        ->post(route('finance.materials.store'), ['name' => '', 'unit_cost' => -1, 'quantity_per_client' => 1])
        ->assertSessionHasErrors(['name', 'unit_cost']);

    $this->actingAs($this->admin)->delete(route('finance.materials.destroy', $material))->assertRedirect();

    expect(Material::count())->toBe(0);
});

test('a user without finance access cannot open the page or change materials', function () {
    $teknisi = User::factory()->create(['roles' => ['teknisi']]);

    $this->actingAs($teknisi)->get(route('finance.investasi'))->assertForbidden();
    $this->actingAs($teknisi)
        ->post(route('finance.materials.store'), ['name' => 'Modem', 'unit_cost' => 1, 'quantity_per_client' => 1])
        ->assertForbidden();
});

test('clients on the TITIP package are left out of the investment report', function () {
    $package = investmentPackage(['price' => 100000]);
    $titip = investmentPackage(['name' => 'TITIP', 'price' => 10000]);
    Material::factory()->create(['unit_cost' => 288000, 'quantity_per_client' => 1]);

    installedClient($package);
    installedClient($titip);
    installedClient($titip);

    $this->actingAs($this->admin)
        ->get(route('finance.investasi'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('summary.clients', 1)
            ->where('summary.total_investment', 288000)
            ->where('materials.0.quantity_used', 1)
            ->has('packages', 1)
            ->has('clients', 1));
});

test('a suspended duplicate hidden from data client does not show up in the report', function () {
    $package = investmentPackage(['price' => 100000]);
    Material::factory()->create(['unit_cost' => 100000, 'quantity_per_client' => 1]);
    $active = installedClient($package);
    $active->update(['name' => 'Jiono']);
    installedClient($package, status: Client::STATUS_SUSPENDED)->update(['name' => 'JIONO']);
    installedClient($package, status: Client::STATUS_INACTIVE);

    $report = app(ClientInvestmentService::class)->report();

    expect(array_column($report['clients'], 'id'))->toBe([$active->id])
        ->and($report['summary']['clients'])->toBe(1)
        ->and($report['summary']['total_investment'])->toBe(100000.0)
        ->and($report['materials'][0]['quantity_used'])->toBe(1.0);
});

test('running cost is only bandwidth and tax, averaged over months that have data', function () {
    $package = investmentPackage(['price' => 100000]);
    Material::factory()->create(['unit_cost' => 100000, 'quantity_per_client' => 1]);
    installedClient($package);
    installedClient($package);

    // Only November was entered: Sep and Oct must not dilute it.
    Expense::factory()->create(['spent_at' => '2026-11-25', 'category' => 'bandwidth', 'amount' => 600000]);
    Expense::factory()->create(['spent_at' => '2026-11-25', 'category' => 'pajak', 'amount' => 200000]);
    Expense::factory()->create(['spent_at' => '2026-11-25', 'category' => 'gaji', 'amount' => 9000000]);

    $this->actingAs($this->admin)
        ->get(route('finance.investasi'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('summary.overhead_per_client', 400000)
            ->where('clients.0.monthly_profit', -300000));
});

test('each client pays the bandwidth of the source its router IP falls in', function () {
    $package = investmentPackage(['name' => 'Alpha', 'price' => 100000]);
    Material::factory()->create(['unit_cost' => 100000, 'quantity_per_client' => 1]);

    BandwidthSource::factory()->create(['name' => 'Gaiatri', 'ip_prefix' => '172.20.33', 'cost_type' => 'fixed', 'cost' => 600000]);
    BandwidthSource::factory()->create(['name' => 'Per IP', 'ip_prefix' => '172.20.35.', 'cost_type' => 'per_ip', 'cost' => 55000]);

    foreach (['172.20.33.2', '172.20.33.3', '172.20.33.4'] as $ip) {
        installedClient($package)->update(['router_ip' => $ip]);
    }
    installedClient($package)->update(['router_ip' => '172.20.35.9']);
    installedClient($package)->update(['router_ip' => 'P1-BCM-G5-TUPON']);

    // Tax is shared by all 5 clients: 100.000 / 5 = 20.000. Bandwidth expenses are ignored once sources exist.
    Expense::factory()->create(['spent_at' => '2026-11-25', 'category' => 'pajak', 'amount' => 100000]);
    Expense::factory()->create(['spent_at' => '2026-11-25', 'category' => 'bandwidth', 'amount' => 9999999]);

    $rows = collect(app(ClientInvestmentService::class)->report()['clients']);

    expect($rows->groupBy(fn (array $row) => $row['bandwidth_source'] ?? 'none')->map(fn ($group) => $group->pluck('overhead')->unique()->all())->all())
        ->toEqual(['Gaiatri' => [220000.0], 'Per IP' => [75000.0], 'none' => [20000.0]]);
});

test('bandwidth sources can be created, updated and deleted', function () {
    $this->actingAs($this->admin)
        ->post(route('finance.bandwidth-sources.store'), ['name' => 'DBN', 'ip_prefix' => '10.10.1', 'cost_type' => 'fixed', 'cost' => 1000000])
        ->assertSessionHasNoErrors();

    $source = BandwidthSource::where('name', 'DBN')->firstOrFail();

    $this->actingAs($this->admin)
        ->put(route('finance.bandwidth-sources.update', $source), ['name' => 'DBN', 'ip_prefix' => '10.10.2', 'cost_type' => 'per_ip', 'cost' => 55000])
        ->assertSessionHasNoErrors();
    expect($source->refresh()->ip_prefix)->toBe('10.10.2');

    $this->actingAs($this->admin)
        ->post(route('finance.bandwidth-sources.store'), ['name' => 'Bad', 'ip_prefix' => 'abc', 'cost_type' => 'fixed', 'cost' => 1])
        ->assertSessionHasErrors('ip_prefix');

    $this->actingAs($this->admin)->delete(route('finance.bandwidth-sources.destroy', $source));
    expect(BandwidthSource::count())->toBe(0);
});

test('a client pinned to a bandwidth source ignores its IP match', function () {
    $package = investmentPackage(['price' => 100000]);
    Material::factory()->create(['unit_cost' => 100000, 'quantity_per_client' => 1]);
    $gaiatri = BandwidthSource::factory()->create(['name' => 'Gaiatri', 'ip_prefix' => '172.20.33', 'cost_type' => 'fixed', 'cost' => 100000]);
    $perIp = BandwidthSource::factory()->create(['name' => 'Per IP', 'ip_prefix' => '172.20.35', 'cost_type' => 'per_ip', 'cost' => 55000]);

    $client = installedClient($package);
    $client->update(['router_ip' => '172.20.33.5']);

    $this->actingAs($this->admin)
        ->patch(route('finance.clients.bandwidth-source', $client), ['bandwidth_source_id' => $perIp->id])
        ->assertSessionHasNoErrors();

    $row = app(ClientInvestmentService::class)->report()['clients'][0];
    expect($row['bandwidth_source'])->toBe('Per IP')->and($row['overhead'])->toBe(55000.0);

    $this->actingAs($this->admin)
        ->patch(route('finance.clients.bandwidth-source', $client), ['bandwidth_source_id' => null]);

    expect(app(ClientInvestmentService::class)->report()['clients'][0]['bandwidth_source'])->toBe('Gaiatri');
});

test('packages with the same price report how many clients pay no bandwidth', function () {
    $thirty = investmentPackage(['name' => 'Alpha', 'price' => 110000]);
    $fortyFive = investmentPackage(['name' => 'Beta', 'price' => 110000]);
    installedClient($thirty)->update(['router_ip' => '172.20.33.2']);
    installedClient($fortyFive)->update(['router_ip' => '172.20.33.3']);
    installedClient($fortyFive)->update(['router_ip' => '172.20.35.9']);

    expect(array_column(app(ClientInvestmentService::class)->report()['packages'], 'clients_without_source'))->toBe([0, 0]);

    BandwidthSource::factory()->create(['ip_prefix' => '172.20.33', 'cost_type' => 'fixed', 'cost' => 60000]);

    $packages = app(ClientInvestmentService::class)->report()['packages'];

    expect(array_column($packages, 'clients_without_source'))->toBe([0, 1])
        ->and(array_column($packages, 'monthly_profit'))->toBe([80000.0, 95000.0]);
});

test('the report carries the figures each package breakdown is worked out from', function () {
    $package = investmentPackage(['price' => 100000]);
    installedClient($package)->update(['router_ip' => '172.20.33.2']);
    installedClient($package)->update(['router_ip' => '172.20.33.3']);
    installedClient($package)->update(['router_ip' => '172.20.35.9']);
    BandwidthSource::factory()->create(['name' => 'Gaiatri', 'ip_prefix' => '172.20.33', 'cost_type' => 'fixed', 'cost' => 60000]);
    Expense::factory()->create(['spent_at' => '2026-10-25', 'category' => 'pajak', 'amount' => 20000]);
    Expense::factory()->create(['spent_at' => '2026-11-25', 'category' => 'pajak', 'amount' => 40000]);

    $report = app(ClientInvestmentService::class)->report();

    expect($report['cost_basis'])->toBe([
        'pooled' => false,
        'shared' => ['average' => 30000.0, 'total' => 60000.0, 'months' => ['2026-10', '2026-11'], 'clients' => 3, 'share' => 10000.0],
        'sources' => [['name' => 'Gaiatri', 'cost_type' => 'fixed', 'cost' => 60000.0, 'clients' => 2]],
    ])->and(collect($report['clients'])->pluck('bandwidth_cost')->sort()->values()->all())->toBe([0.0, 30000.0, 30000.0]);
});
