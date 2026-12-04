<?php

use App\Models\User;
use App\Services\PonCalculator;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    config([
        'pon.power_thresholds' => [
            'good_min_dbm' => -24.0,
            'warning_min_dbm' => -27.0,
            'overload_max_dbm' => -8.0,
        ],
    ]);
});

test('power is classified against the configured thresholds', function (?float $power, bool $checkOverload, string $expected) {
    expect(PonCalculator::powerStatus($power, $checkOverload))->toBe($expected);
})->with([
    'unknown' => [null, true, 'unknown'],
    'good' => [-20.0, true, 'good'],
    'good at boundary' => [-24.0, true, 'good'],
    'warning' => [-25.5, true, 'warning'],
    'warning at boundary' => [-27.0, true, 'warning'],
    'low' => [-27.01, true, 'low'],
    'overload' => [-7.5, true, 'overload'],
    'overload boundary is still good' => [-8.0, true, 'good'],
    'strong without overload check' => [-3.0, false, 'good'],
]);

test('thresholds follow the config', function () {
    config(['pon.power_thresholds.good_min_dbm' => -22.0]);

    expect(PonCalculator::powerStatus(-23.0))->toBe('warning');
});

test('topology page shares the power thresholds with the frontend', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('network.topology'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('network/Topology')
            ->where('ponConfig.powerThresholds.goodMinDbm', -24)
            ->where('ponConfig.powerThresholds.warningMinDbm', -27)
            ->where('ponConfig.powerThresholds.overloadMaxDbm', -8),
        );
});
