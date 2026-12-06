<?php

namespace App\Pricing;

use App\Support\Money;
use InvalidArgumentException;

/**
 * The published Pixelforge price list: the payload of GET /v1/pricing.
 */
final readonly class PriceList
{
    public const array SIZES = ['1024x1024', '1536x1024', '1024x1536'];

    public const array QUALITIES = ['low', 'medium', 'high'];

    /**
     * @param  array<string, string>  $rates  USD per 1M tokens, keyed by token type
     * @param  array<string, mixed>  $tokens  the "tokens" section of the pricing payload
     */
    public function __construct(
        public array $rates,
        public array $tokens,
    ) {}

    /** @param  array<string, mixed>  $payload */
    public static function fromPayload(array $payload): self
    {
        foreach (['rates', 'tokens'] as $key) {
            if (! isset($payload[$key]) || ! is_array($payload[$key])) {
                throw new InvalidArgumentException("Pricing payload is missing [{$key}].");
            }
        }

        return new self($payload['rates'], $payload['tokens']);
    }

    /** Nanodollars for one token of the given type. */
    public function nanoPerToken(string $tokenType): int
    {
        return Money::nanoPerTokenFromRate($this->rates[$tokenType]
            ?? throw new InvalidArgumentException("No rate for [{$tokenType}]."));
    }

    public function charactersPerTextToken(): int
    {
        return (int) $this->tokens['characters_per_text_token'];
    }

    /** The fraction by which the real text token count may differ from the estimate, e.g. 0.15. */
    public function textTokenVariance(): float
    {
        return (float) $this->tokens['text_token_variance'];
    }

    public function tokensPerReferenceImage(): int
    {
        return (int) $this->tokens['per_reference_image'];
    }

    public function outputTokens(string $quality, string $size): int
    {
        return (int) ($this->tokens['output'][$quality][$size]
            ?? throw new InvalidArgumentException("No output token count for {$quality} {$size}."));
    }

    /** @return array{min: int, max: int} */
    public function reasoningTokens(string $quality): array
    {
        $range = $this->tokens['reasoning'][$quality]
            ?? throw new InvalidArgumentException("No reasoning token range for {$quality}.");

        return ['min' => (int) $range['min'], 'max' => (int) $range['max']];
    }
}
