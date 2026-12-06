<?php

namespace App\Pricing;

use App\Support\Money;

/**
 * Turns token counts into money. Pixelforge never returns a price, so every
 * amount in the app comes from here.
 */
final class CostCalculator
{
    /** Users pay Pixelforge's cost plus this percentage. */
    public const int MARKUP_PERCENT = 25;

    /**
     * The exact provider cost of a finished generation, in nanodollars.
     *
     * @param  array<string, int>  $usage  token counts as reported by Pixelforge
     * @param  array<string, string>  $rates  USD per 1M tokens the generation was created at
     */
    public function providerCost(array $usage, array $rates): int
    {
        $total = 0;

        foreach (['input_text_tokens', 'input_image_tokens', 'output_tokens', 'reasoning_tokens'] as $type) {
            $total += ((int) ($usage[$type] ?? 0)) * Money::nanoPerTokenFromRate($rates[$type]);
        }

        return $total;
    }

    /** What the user pays for a given provider cost, in nanodollars. */
    public function userPrice(int $providerCostNano): int
    {
        return Money::withMarkup($providerCostNano, self::MARKUP_PERCENT);
    }

    /**
     * @param  list<string>  $referenceImages
     */
    public function estimate(PriceList $prices, string $prompt, string $size, string $quality, array $referenceImages = []): Estimate
    {
        $textTokens = (int) ceil(mb_strlen($prompt) / $prices->charactersPerTextToken());
        $textTokensMax = (int) ceil($textTokens * (1 + $prices->textTokenVariance()));

        $imageTokens = count($referenceImages) * $prices->tokensPerReferenceImage();
        $outputTokens = $prices->outputTokens($quality, $size);
        $reasoning = $prices->reasoningTokens($quality);
        $reasoningTypical = intdiv($reasoning['min'] + $reasoning['max'], 2);

        $fixed = $imageTokens * $prices->nanoPerToken('input_image_tokens')
            + $outputTokens * $prices->nanoPerToken('output_tokens');

        $typical = $fixed
            + $textTokens * $prices->nanoPerToken('input_text_tokens')
            + $reasoningTypical * $prices->nanoPerToken('reasoning_tokens');

        $max = $fixed
            + $textTokensMax * $prices->nanoPerToken('input_text_tokens')
            + $reasoning['max'] * $prices->nanoPerToken('reasoning_tokens');

        return new Estimate($typical, $max, $this->userPrice($typical), $this->userPrice($max));
    }
}
