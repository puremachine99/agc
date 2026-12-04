<?php

use App\Services\PonCalculator;

test('ratio loss is read from config', function () {
    expect(PonCalculator::ratioLossDb('1:4'))->toBe(7.2);
    expect(PonCalculator::ratioLossDb(null))->toBeNull();
    expect(PonCalculator::ratioLossDb('unknown'))->toBeNull();
});

test('tap loss is derived from the theoretical split plus excess loss', function () {
    // -10*log10(0.5) = 3.0103 + 0.5 excess = 3.51
    expect(PonCalculator::tapLossDb('50:50', 'small'))->toBe(3.51);
    expect(PonCalculator::tapLossDb('50:50', 'large'))->toBe(3.51);

    // small leg picks the smaller percentage regardless of input order
    expect(PonCalculator::tapLossDb('20:80', 'small'))->toBe(PonCalculator::tapLossDb('80:20', 'small'));
    expect(PonCalculator::tapLossDb(null, 'small'))->toBeNull();
});

test('compute cascades input down to output and next dB', function () {
    $result = PonCalculator::compute(9.0, '1:4', '20:80');

    $ratioLoss = 7.2;
    $tapSmall = round((-10 * log10(0.2)) + 0.5, 2);
    $tapLarge = round((-10 * log10(0.8)) + 0.5, 2);

    expect($result['output_db'])->toBe(round(9.0 - $ratioLoss - $tapSmall, 2));
    expect($result['next_db'])->toBe(round(9.0 - $tapLarge, 2));
});

test('compute without a tap has no next dB', function () {
    $result = PonCalculator::compute(9.0, '1:8', null);

    expect($result['next_db'])->toBeNull();
    expect($result['output_db'])->toBe(round(9.0 - 10.5, 2));
});

test('compute with null input returns nulls', function () {
    expect(PonCalculator::compute(null, '1:4', '50:50'))->toBe([
        'output_db' => null,
        'next_db' => null,
    ]);
});

test('cable loss scales with used length at the configured dB per km', function () {
    expect(PonCalculator::cableLossDb(1000))->toBe(0.35);
    expect(PonCalculator::cableLossDb(50))->toBe(round(0.05 * 0.35, 2));
    expect(PonCalculator::cableLossDb(null))->toBeNull();
    expect(PonCalculator::cableLossDb(0))->toBeNull();
});
