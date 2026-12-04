<?php

use App\Services\SplitterChain;

test('legacy and free-text splitter values are converted into a chain', function () {
    expect(SplitterChain::fromLegacy('1:8', '20:80'))->toBe([
        ['key' => 'A', 'ratio' => '20:80', 'from' => null],
        ['key' => 'B', 'ratio' => '1:8', 'from' => 'A.1'],
    ]);

    expect(SplitterChain::fromLegacy('1:2 → 1:4 (lokal)', null))->toBe([
        ['key' => 'A', 'ratio' => '1:2', 'from' => null],
        ['key' => 'B', 'ratio' => '1:4', 'from' => 'A.1'],
    ]);

    expect(SplitterChain::fromLegacy('1:2 @ +5dB → 1:4', null))->toHaveCount(2);
    expect(SplitterChain::fromLegacy(null, null))->toBe([]);
});

test('a two-stage split leaves the spare first-stage output as the next odp leg', function () {
    $chain = SplitterChain::compute(-10.0, [
        ['key' => 'A', 'ratio' => '1:2', 'from' => null],
        ['key' => 'B', 'ratio' => '1:4', 'from' => 'A.1'],
    ]);

    expect($chain['splitters'][0]['outputs'])->toBe([
        ['output' => 'A.1', 'power' => -13.4, 'role' => 'split'],
        ['output' => 'A.2', 'power' => -13.4, 'role' => 'pass'],
    ]);
    expect($chain['splitters'][1]['input'])->toBe(-13.4);
    expect($chain['client_outputs'])->toBe(['B.1', 'B.2', 'B.3', 'B.4']);
    expect($chain['output_db'])->toBe(-20.6);
    expect($chain['next_db'])->toBe(-13.4);
});

test('a tap feeding a balanced splitter matches the field measurements', function () {
    $chain = SplitterChain::compute(-4.2, [
        ['key' => 'A', 'ratio' => '20:80', 'from' => null],
        ['key' => 'B', 'ratio' => '1:8', 'from' => 'A.1'],
    ]);

    expect($chain['splitters'][1]['input'])->toBe(-11.69);
    expect($chain['output_db'])->toBe(-22.19);
    expect($chain['next_db'])->toBe(-5.67);
    expect($chain['client_outputs'])->toHaveCount(8);
});

test('a single balanced splitter has no next odp leg', function () {
    $chain = SplitterChain::compute(3.0, [['key' => 'A', 'ratio' => '1:4', 'from' => null]]);

    expect($chain['output_db'])->toBe(-4.2);
    expect($chain['next_db'])->toBeNull();
});

test('a box without splitters passes its input straight through', function () {
    $chain = SplitterChain::compute(-8.0, []);

    expect($chain['output_db'])->toBe(-8.0);
    expect($chain['next_db'])->toBeNull();
});

test('invalid chains are rejected', function (array $splitters) {
    expect(SplitterChain::validationError($splitters))->not->toBeNull();
})->with([
    'unknown ratio' => [[['key' => 'A', 'ratio' => '1:3', 'from' => null]]],
    'duplicate key' => [[['key' => 'A', 'ratio' => '1:2', 'from' => null], ['key' => 'A', 'ratio' => '1:4', 'from' => 'A.1']]],
    'feeds from a later splitter' => [[['key' => 'A', 'ratio' => '1:2', 'from' => 'B.1'], ['key' => 'B', 'ratio' => '1:4', 'from' => null]]],
    'output does not exist' => [[['key' => 'A', 'ratio' => '1:2', 'from' => null], ['key' => 'B', 'ratio' => '1:4', 'from' => 'A.3']]],
    'output used twice' => [[['key' => 'A', 'ratio' => '1:2', 'from' => null], ['key' => 'B', 'ratio' => '1:4', 'from' => 'A.1'], ['key' => 'C', 'ratio' => '1:4', 'from' => 'A.1']]],
]);

test('a valid chain passes validation', function () {
    expect(SplitterChain::validationError([
        ['key' => 'A', 'ratio' => '20:80', 'from' => null],
        ['key' => 'B', 'ratio' => '1:2', 'from' => 'A.1'],
        ['key' => 'C', 'ratio' => '1:4', 'from' => 'B.1'],
    ]))->toBeNull();
});
