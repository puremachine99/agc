<?php

use App\Models\Client;
use App\Models\Invoice;
use App\Models\Package;
use App\Models\Sales;
use App\Services\BillingService;

function dueDayClient(string $joinedAt): Client
{
    return Client::create([
        'sales_id' => Sales::factory()->create()->id,
        'package_id' => Package::firstOrCreate(['name' => 'Paket Due'], ['price' => 100000, 'is_active' => true])->id,
        'name' => 'Client '.$joinedAt,
        'status' => 'active',
        'joined_at' => $joinedAt,
    ]);
}

test('the billing day is the day of installation', function () {
    $client = dueDayClient('2026-01-20');

    expect($client->billing_due_day)->toBe(20);

    $client->update(['joined_at' => '2026-01-07']);

    expect($client->fresh()->billing_due_day)->toBe(7);
});

test('installed on the 20th, the first bill is the next month, due on the 20th', function () {
    $client = dueDayClient('2026-01-20');
    $billing = app(BillingService::class);

    expect($billing->billingSkipReason($client, 1, 2026))->toBe('too_new')
        ->and($billing->billingSkipReason($client, 2, 2026))->toBeNull()
        ->and($billing->firstBillingSchedule($client))->toBe([
            'due_day' => 20,
            'period' => '2026-02',
            'due_date' => '2026-02-20',
            'days_after_join' => 31,
        ]);

    $billing->generateMonthlyInvoices(1, 2026);
    $billing->generateMonthlyInvoices(2, 2026);

    expect(Invoice::sole()->period_month)->toBe(2)
        ->and(Invoice::sole()->due_date->toDateString())->toBe('2026-02-20');
});

test('a client installed late in February is still billed in March, not a month later', function () {
    $client = dueDayClient('2026-02-25');

    expect(app(BillingService::class)->firstBillingSchedule($client)['due_date'])->toBe('2026-03-25');
});

test('installed on the 31st, a shorter month falls due on its last day', function () {
    $client = dueDayClient('2026-01-31');
    $billing = app(BillingService::class);

    expect($billing->dueDateFor($client, 2, 2026)->toDateString())->toBe('2026-02-28')
        ->and($billing->dueDateFor($client, 3, 2026)->toDateString())->toBe('2026-03-31')
        ->and($billing->dueDateFor($client, 4, 2026)->toDateString())->toBe('2026-04-30');
});

test('installed in December, the first bill is January of the next year', function () {
    $client = dueDayClient('2026-12-10');

    expect(app(BillingService::class)->firstBillingSchedule($client)['due_date'])->toBe('2027-01-10');
});
