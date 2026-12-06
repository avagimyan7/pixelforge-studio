<?php

use App\Support\Money;

test('converts decimal dollars to nanodollars exactly', function () {
    expect(Money::nanoFromUsd('0.046125000'))->toBe(46_125_000)
        ->and(Money::nanoFromUsd('1'))->toBe(1_000_000_000)
        ->and(Money::nanoFromUsd('0.373875'))->toBe(373_875_000);
});

test('formats nanodollars with nine decimals like Pixelforge', function () {
    expect(Money::toUsd(46_125_000))->toBe('0.046125000')
        ->and(Money::toUsd(1_000_000_000))->toBe('1.000000000')
        ->and(Money::toUsd(0))->toBe('0.000000000')
        ->and(Money::toUsd(-1_500))->toBe('-0.000001500');
});

test('one token at one dollar per million is a thousand nanodollars', function () {
    expect(Money::nanoPerTokenFromRate('1.00'))->toBe(1_000)
        ->and(Money::nanoPerTokenFromRate('12.50'))->toBe(12_500)
        ->and(Money::nanoPerTokenFromRate('40.00'))->toBe(40_000);
});

test('rejects a rate that does not divide into whole nanodollars per token', function () {
    Money::nanoPerTokenFromRate('0.0000001');
})->throws(InvalidArgumentException::class);

test('rejects amounts with more than nine decimals', function () {
    Money::nanoFromUsd('0.0000000001');
})->throws(InvalidArgumentException::class);

test('markup rounds half up on the last nanodollar', function () {
    expect(Money::withMarkup(100, 25))->toBe(125)
        ->and(Money::withMarkup(1, 25))->toBe(1)   // 1.25 → 1
        ->and(Money::withMarkup(2, 25))->toBe(3)   // 2.5 → 3
        ->and(Money::withMarkup(0, 25))->toBe(0);
});
