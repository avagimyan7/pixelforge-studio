<?php

namespace App\Pixelforge;

use App\Pricing\PriceList;
use Illuminate\Support\Facades\Cache;

/**
 * The current Pixelforge price list. Rates can change, so we read them from
 * GET /v1/pricing instead of hardcoding them, and cache them for a few minutes.
 * A generation is billed at the rates on the generation itself, never these.
 */
class PricingRepository
{
    private const string CACHE_KEY = 'pixelforge.pricing';

    public function __construct(private readonly PixelforgeClient $client) {}

    public function current(): PriceList
    {
        return PriceList::fromPayload(
            Cache::remember(self::CACHE_KEY, now()->addMinutes(10), fn () => $this->client->pricing()),
        );
    }
}
