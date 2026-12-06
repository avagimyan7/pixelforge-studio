<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Every Pixelforge webhook event we have acted on, once per event id.
 *
 * @property int $id
 * @property string $event_id
 * @property string $type
 * @property string|null $generation_id
 * @property int|null $delivery_attempt
 * @property array<string, mixed> $payload
 */
class WebhookEvent extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['payload' => 'array'];
    }

    /** @return BelongsTo<Generation, $this> */
    public function generation(): BelongsTo
    {
        return $this->belongsTo(Generation::class);
    }
}
