<?php

namespace App\Http\Presenters;

use App\Models\Generation;
use App\Support\Money;

/**
 * What the History page needs to know about a generation.
 */
final class GenerationPresenter
{
    /** @return array<string, mixed> */
    public static function present(Generation $generation): array
    {
        $imageExpired = $generation->image_url_expires_at?->isPast() ?? false;

        return [
            'id' => $generation->id,
            'pixelforge_id' => $generation->pixelforge_id,
            'status' => $generation->status->value,
            'prompt' => $generation->prompt,
            'size' => $generation->size,
            'quality' => $generation->quality,
            'reference_images' => $generation->reference_images,
            'notice' => $generation->notice,
            'error_code' => $generation->error_code,
            'error_message' => $generation->error_message,
            'estimate' => [
                'typical' => self::money($generation->estimate_typical_nano),
                'max' => self::money($generation->estimate_max_nano),
            ],
            'cost' => $generation->user_cost_nano === null ? null : self::money($generation->user_cost_nano),
            'usage' => $generation->usage,
            'image_url' => $imageExpired ? null : $generation->image_url,
            'image_expired' => $imageExpired,
            'created_at' => $generation->created_at->toIso8601String(),
            'completed_at' => $generation->completed_at?->toIso8601String(),
        ];
    }

    /** @return array{display: string, exact: string} */
    public static function money(int $nano): array
    {
        return ['display' => Money::display($nano), 'exact' => Money::toUsd($nano)];
    }
}
