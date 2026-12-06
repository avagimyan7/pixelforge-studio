<?php

namespace App\Models;

use App\Enums\GenerationStatus;
use Carbon\CarbonInterface;
use Database\Factories\GenerationFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One image a user asked for. Money columns are integer nanodollars.
 *
 * @property string $id
 * @property int $user_id
 * @property string|null $pixelforge_id
 * @property GenerationStatus $status
 * @property string $prompt
 * @property string $size
 * @property string $quality
 * @property list<string> $reference_images
 * @property int $estimate_typical_nano
 * @property int $estimate_max_nano
 * @property int|null $provider_cost_nano
 * @property int|null $user_cost_nano
 * @property array<string, string> $rates
 * @property array<string, int>|null $usage
 * @property string|null $image_url
 * @property CarbonInterface|null $image_url_expires_at
 * @property string|null $error_code
 * @property string|null $error_message
 * @property string|null $notice
 * @property CarbonInterface|null $started_at
 * @property CarbonInterface|null $completed_at
 * @property CarbonInterface $created_at
 * @property CarbonInterface $updated_at
 */
class Generation extends Model
{
    /** @use HasFactory<GenerationFactory> */
    use HasFactory, HasUlids;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'status' => GenerationStatus::class,
            'reference_images' => 'array',
            'rates' => 'array',
            'usage' => 'array',
            'estimate_typical_nano' => 'integer',
            'estimate_max_nano' => 'integer',
            'provider_cost_nano' => 'integer',
            'user_cost_nano' => 'integer',
            'image_url_expires_at' => 'datetime',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @param  Builder<self>  $query */
    public function scopeInFlight(Builder $query): void
    {
        $query->whereIn('status', [GenerationStatus::Queued, GenerationStatus::Processing]);
    }

    /**
     * Pixelforge has told us the final outcome, so nothing may change it any more.
     * A failure we recorded ourselves without ever hearing from Pixelforge isn't settled:
     * if Pixelforge turns out to have the generation after all, its word wins.
     */
    public function isSettled(): bool
    {
        return $this->status->isFinal() && $this->pixelforge_id !== null;
    }

    /**
     * The body of POST /v1/generations. Always built from the stored row, so a retry sends the same parameters.
     *
     * @return array<string, mixed>
     */
    public function toPixelforgeRequest(): array
    {
        return array_filter([
            'prompt' => $this->prompt,
            'size' => $this->size,
            'quality' => $this->quality,
            'reference_images' => $this->reference_images ?: null,
            'metadata' => [
                'generation_id' => $this->id,
                'user_id' => (string) $this->user_id,
            ],
        ], fn ($value) => $value !== null);
    }
}
