<?php

namespace App\Support;

use InvalidArgumentException;

/**
 * Money is stored as integer nanodollars (1 USD = 1_000_000_000 nanodollars).
 *
 * Pixelforge bills one token at "$X per 1M tokens", so one token at $1.00/1M is
 * exactly 1000 nanodollars. Integers never drift, which lets our provider costs
 * match Pixelforge's nine-decimal cost_usd to the last digit.
 */
final class Money
{
    public const int NANO_PER_USD = 1_000_000_000;

    /** Convert a decimal USD string such as "0.046125000" to nanodollars. */
    public static function nanoFromUsd(string $usd): int
    {
        if (! is_numeric($usd) || ! preg_match('/^-?\d+(\.\d{1,9})?$/', $usd)) {
            throw new InvalidArgumentException("Not a USD amount with at most nine decimals: {$usd}");
        }

        return (int) bcmul($usd, (string) self::NANO_PER_USD, 0);
    }

    /** Nanodollars for one token, from a "USD per 1M tokens" rate string such as "12.50". */
    public static function nanoPerTokenFromRate(string $ratePerMillion): int
    {
        $nanoPerMillion = self::nanoFromUsd($ratePerMillion);

        if ($nanoPerMillion % 1_000_000 !== 0) {
            throw new InvalidArgumentException("Rate is not a whole number of nanodollars per token: {$ratePerMillion}");
        }

        return intdiv($nanoPerMillion, 1_000_000);
    }

    /** Exact decimal string with nine decimals, the same shape Pixelforge uses. */
    public static function toUsd(int $nano): string
    {
        $sign = $nano < 0 ? '-' : '';
        $nano = abs($nano);

        return sprintf('%s%d.%09d', $sign, intdiv($nano, self::NANO_PER_USD), $nano % self::NANO_PER_USD);
    }

    /** Rounded for people to read, e.g. "$0.3819". Ledgers and reports keep the exact value. */
    public static function display(int $nano, int $decimals = 4): string
    {
        $unit = 10 ** (9 - $decimals);
        $rounded = intdiv(abs($nano) + intdiv($unit, 2), $unit);
        $sign = $nano < 0 ? '-' : '';

        return sprintf('%s$%d.%0'.$decimals.'d', $sign, intdiv($rounded, 10 ** $decimals), $rounded % 10 ** $decimals);
    }

    /** Apply a percentage markup, rounding half up on the last nanodollar. */
    public static function withMarkup(int $nano, int $percent): int
    {
        return intdiv($nano * (100 + $percent) + 50, 100);
    }
}
