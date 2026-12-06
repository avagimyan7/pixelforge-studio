<?php

use App\Pricing\CostCalculator;
use App\Pricing\PriceList;
use App\Support\Money;

/**
 * The published price list from GET /v1/pricing, as documented.
 */
function documentedPriceList(): PriceList
{
    return PriceList::fromPayload([
        'rates' => [
            'input_text_tokens' => '5.00',
            'input_image_tokens' => '10.00',
            'output_tokens' => '40.00',
            'reasoning_tokens' => '12.50',
        ],
        'tokens' => [
            'characters_per_text_token' => 4,
            'text_token_variance' => 0.15,
            'per_reference_image' => 765,
            'output' => [
                'low' => ['1024x1024' => 280, '1536x1024' => 420, '1024x1536' => 420],
                'medium' => ['1024x1024' => 1100, '1536x1024' => 1650, '1024x1536' => 1650],
                'high' => ['1024x1024' => 4300, '1536x1024' => 6450, '1024x1536' => 6450],
            ],
            'reasoning' => [
                'low' => ['min' => 0, 'max' => 500],
                'medium' => ['min' => 200, 'max' => 2000],
                'high' => ['min' => 1000, 'max' => 8000],
            ],
        ],
    ]);
}

test('actual provider cost matches the documented succeeded generation', function () {
    $calculator = new CostCalculator;

    $cost = $calculator->providerCost(
        usage: ['input_text_tokens' => 12, 'input_image_tokens' => 765, 'output_tokens' => 6450, 'reasoning_tokens' => 3184, 'total_tokens' => 10411],
        rates: documentedPriceList()->rates,
    );

    // 12×5 + 765×10 + 6450×40 + 3184×12.5 dollars per 1M tokens
    expect(Money::toUsd($cost))->toBe('0.305510000')
        ->and(Money::toUsd($calculator->userPrice($cost)))->toBe('0.381887500');
});

test('the worked example maximum from the docs is 0.373875000', function () {
    $estimate = (new CostCalculator)->estimate(
        documentedPriceList(),
        prompt: str_repeat('a', 400),
        size: '1536x1024',
        quality: 'high',
        referenceImages: ['https://example.com/1.png', 'https://example.com/2.png'],
    );

    expect(Money::toUsd($estimate->providerMaxNano))->toBe('0.373875000')
        ->and(Money::toUsd($estimate->userMaxNano))->toBe('0.467343750');
});

test('typical estimate uses the plain text estimate and the middle of the reasoning range', function () {
    $estimate = (new CostCalculator)->estimate(documentedPriceList(), 'A cat', '1024x1024', 'low');

    // text ceil(5/4)=2 → 2×5000; output 280×40000; reasoning (0+500)/2=250 × 12500
    expect($estimate->providerTypicalNano)->toBe(2 * 5_000 + 280 * 40_000 + 250 * 12_500)
        // text ceil(2×1.15)=3; reasoning max 500
        ->and($estimate->providerMaxNano)->toBe(3 * 5_000 + 280 * 40_000 + 500 * 12_500)
        ->and($estimate->userTypicalNano)->toBe(Money::withMarkup($estimate->providerTypicalNano, 25));
});

test('text tokens count unicode characters, not bytes', function () {
    $calculator = new CostCalculator;

    $latin = $calculator->estimate(documentedPriceList(), str_repeat('a', 8), '1024x1024', 'low');
    $cyrillic = $calculator->estimate(documentedPriceList(), str_repeat('я', 8), '1024x1024', 'low');

    expect($cyrillic->providerTypicalNano)->toBe($latin->providerTypicalNano);
});

test('usage with zero tokens costs nothing', function () {
    expect((new CostCalculator)->providerCost([], documentedPriceList()->rates))->toBe(0);
});
