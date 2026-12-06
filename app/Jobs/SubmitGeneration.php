<?php

namespace App\Jobs;

use App\Generations\GenerationSync;
use App\Models\Generation;
use App\Pixelforge\PixelforgeClient;
use App\Pixelforge\PixelforgeException;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Sends a generation to Pixelforge, waiting out limits and overloads.
 *
 * Every attempt sends the same parameters with our generation id as the
 * Idempotency-Key, so a retry after a lost answer never creates (or bills)
 * a second generation.
 */
class SubmitGeneration implements ShouldQueue
{
    use Queueable;

    /** Attempts before we give up and tell the user; each wait grows. */
    public const int MAX_ATTEMPTS = 10;

    public int $tries = self::MAX_ATTEMPTS;

    public function __construct(public Generation $generation) {}

    public function handle(PixelforgeClient $client, GenerationSync $sync): void
    {
        $generation = $this->generation->refresh();

        // A webhook can beat our own POST; then there is nothing left to do.
        if ($generation->pixelforge_id !== null || $generation->status->isFinal()) {
            return;
        }

        try {
            $object = $client->createGeneration($generation->toPixelforgeRequest(), $generation->id);
        } catch (PixelforgeException $e) {
            $this->handleError($generation, $e, $sync);

            return;
        }

        $sync->apply($generation, $object);
    }

    private function handleError(Generation $generation, PixelforgeException $e, GenerationSync $sync): void
    {
        if ($e->isRetryable() && $this->attempts() < self::MAX_ATTEMPTS) {
            $generation->update(['notice' => $this->noticeFor($e)]);
            $this->release($this->delayFor($e));

            return;
        }

        report($e);

        $sync->failBeforeSubmission($generation, $e->errorCode, $this->messageFor($e));
    }

    /** Respect Retry-After, and back off further on each attempt (2, 4, 8 … up to 60 seconds). */
    private function delayFor(PixelforgeException $e): int
    {
        $backoff = min(2 ** $this->attempts(), 60);

        return max($e->retryAfter ?? 0, $backoff);
    }

    private function noticeFor(PixelforgeException $e): string
    {
        return match ($e->errorCode) {
            'concurrency_limit_exceeded' => 'Waiting for a free slot at Pixelforge.',
            'rate_limit_exceeded' => 'Pixelforge asked us to slow down. Retrying shortly.',
            'overloaded' => 'Pixelforge is overloaded. Retrying shortly.',
            default => 'Could not reach Pixelforge. Retrying shortly.',
        };
    }

    private function messageFor(PixelforgeException $e): string
    {
        return match ($e->errorCode) {
            'content_policy_violation' => 'Pixelforge rejected this prompt under its content policy.',
            'daily_limit_exceeded' => 'Pixelforge\'s daily generation quota is used up. Try again after midnight UTC.',
            'validation_failed' => 'Pixelforge did not accept the request: '.$e->getMessage(),
            'overloaded', 'rate_limit_exceeded', 'concurrency_limit_exceeded', 'connection_error' => 'Pixelforge stayed busy, so we gave up after several tries. Please try again.',
            default => 'Pixelforge could not take this request ('.$e->errorCode.').',
        };
    }
}
