<?php

namespace App\Pricing;

use App\Support\Money;

/**
 * What a generation is expected to cost before Pixelforge runs it.
 *
 * Text and reasoning token counts are only known once a generation finishes,
 * so the estimate is a range. "typical" uses the plain text estimate and the
 * middle of the reasoning range; "max" assumes the most tokens possible.
 */
final readonly class Estimate
{
    public function __construct(
        public int $providerTypicalNano,
        public int $providerMaxNano,
        public int $userTypicalNano,
        public int $userMaxNano,
    ) {}

    /** @return array<string, string> */
    public function toArray(): array
    {
        return [
            'provider_typical' => Money::toUsd($this->providerTypicalNano),
            'provider_max' => Money::toUsd($this->providerMaxNano),
            'user_typical' => Money::toUsd($this->userTypicalNano),
            'user_max' => Money::toUsd($this->userMaxNano),
        ];
    }
}
