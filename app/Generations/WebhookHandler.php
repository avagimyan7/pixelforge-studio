<?php

namespace App\Generations;

use App\Models\Generation;
use App\Models\WebhookEvent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Acts on a verified Pixelforge webhook event, at most once per event id.
 */
class WebhookHandler
{
    public function __construct(private readonly GenerationSync $sync) {}

    /**
     * @param  array<string, mixed>  $event
     * @return bool false when the event was a repeat and was ignored
     */
    public function handle(array $event, ?int $deliveryAttempt = null): bool
    {
        $object = $event['data']['object'] ?? null;
        $generation = is_array($object) && str_starts_with((string) $event['type'], 'generation.')
            ? $this->findGeneration($object)
            : null;

        // Recording the event and acting on it commit together: if acting fails,
        // the event isn't recorded either, and Pixelforge's retry gets a clean second chance.
        return DB::transaction(function () use ($event, $object, $generation, $deliveryAttempt) {
            $inserted = WebhookEvent::query()->insertOrIgnore([
                'event_id' => (string) $event['id'],
                'type' => (string) $event['type'],
                'generation_id' => $generation?->id,
                'delivery_attempt' => $deliveryAttempt,
                'payload' => json_encode($event),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            if ($inserted === 0) {
                return false;
            }

            if ($generation !== null) {
                $this->sync->apply($generation, $object);
            } elseif (is_array($object)) {
                Log::warning('Pixelforge webhook for a generation we do not know.', ['event' => $event['id']]);
            }

            return true;
        });
    }

    /** @param  array<string, mixed>  $object */
    private function findGeneration(array $object): ?Generation
    {
        $pixelforgeId = $object['id'] ?? null;
        $ourId = $object['metadata']['generation_id'] ?? null;

        return (is_string($pixelforgeId) ? Generation::query()->where('pixelforge_id', $pixelforgeId)->first() : null)
            ?? (is_string($ourId) ? Generation::query()->whereKey($ourId)->first() : null);
    }
}
