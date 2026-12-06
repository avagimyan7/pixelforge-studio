<?php

namespace App\Generations;

use App\Enums\GenerationStatus;
use App\Models\Generation;
use App\Pricing\CostCalculator;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

/**
 * Moves a generation to the state Pixelforge reports, wherever the report comes
 * from: the answer to our POST, a webhook, or polling. All three go through here.
 *
 * Reports can arrive twice and in any order, so a status only ever moves forward
 * (queued → processing → succeeded | failed) and a settled generation never changes.
 * The cost is recorded and charged exactly once: on the step into "succeeded".
 */
class GenerationSync
{
    public function __construct(
        private readonly CostCalculator $calculator,
        private readonly Credits $credits,
    ) {}

    /**
     * @param  array<string, mixed>  $object  a Pixelforge generation object
     */
    public function apply(Generation $generation, array $object): Generation
    {
        return DB::transaction(function () use ($generation, $object) {
            // Lock the row so two deliveries of the same news can't both act on it.
            $generation = Generation::query()->lockForUpdate()->findOrFail($generation->id);

            if ($generation->isSettled()) {
                return $generation;
            }

            $incoming = GenerationStatus::from((string) $object['status']);
            $knownToPixelforge = $generation->pixelforge_id !== null;

            $generation->pixelforge_id = (string) $object['id'];
            $generation->rates = $object['rates'] ?? $generation->rates;
            $generation->started_at ??= $this->time($object['started_at'] ?? null);

            // An older report than what we know: keep the id, ignore the status.
            // (A failure we recorded without hearing from Pixelforge always yields.)
            $isNews = (! $knownToPixelforge && $generation->status->isFinal())
                || $incoming->rank() > $generation->status->rank();

            if (! $isNews) {
                $generation->save();

                return $generation;
            }

            if ($generation->status->isFinal()) {
                // Our own "failed" was a guess; Pixelforge has the generation after all.
                $generation->forceFill([
                    'error_code' => null,
                    'error_message' => null,
                    'provider_cost_nano' => null,
                    'user_cost_nano' => null,
                    'completed_at' => null,
                ]);
            }

            $generation->status = $incoming;

            match ($incoming) {
                GenerationStatus::Succeeded => $this->succeed($generation, $object),
                GenerationStatus::Failed => $this->fail(
                    $generation,
                    (string) ($object['error']['code'] ?? 'generation_failed'),
                    (string) ($object['error']['message'] ?? 'The generation failed.'),
                    $this->time($object['completed_at'] ?? null),
                ),
                default => $generation->notice = null,
            };

            $generation->save();

            if ($incoming === GenerationStatus::Succeeded) {
                $this->credits->charge($generation);
            }

            return $generation;
        });
    }

    /**
     * Fail a generation Pixelforge never accepted (or never answered about). It costs nothing.
     */
    public function failBeforeSubmission(Generation $generation, string $code, string $message): Generation
    {
        return DB::transaction(function () use ($generation, $code, $message) {
            $generation = Generation::query()->lockForUpdate()->findOrFail($generation->id);

            if ($generation->pixelforge_id !== null || $generation->status->isFinal()) {
                return $generation;
            }

            $generation->status = GenerationStatus::Failed;
            $this->fail($generation, $code, $message, now());
            $generation->save();

            return $generation;
        });
    }

    /** @param  array<string, mixed>  $object */
    private function succeed(Generation $generation, array $object): void
    {
        $usage = (array) $object['usage'];

        $generation->usage = $usage;
        $generation->provider_cost_nano = $this->calculator->providerCost($usage, $generation->rates);
        $generation->user_cost_nano = $this->calculator->userPrice($generation->provider_cost_nano);
        $generation->image_url = $object['image_url'] ?? null;
        $generation->image_url_expires_at = $this->time($object['image_url_expires_at'] ?? null);
        $generation->completed_at = $this->time($object['completed_at'] ?? null) ?? now();
        $generation->notice = null;
    }

    private function fail(Generation $generation, string $code, string $message, ?CarbonInterface $completedAt): void
    {
        // Failed generations are free.
        $generation->provider_cost_nano = 0;
        $generation->user_cost_nano = 0;
        $generation->error_code = $code;
        $generation->error_message = $message;
        $generation->completed_at = $completedAt ?? now();
        $generation->notice = null;
    }

    private function time(mixed $value): ?CarbonInterface
    {
        return is_string($value) ? Date::parse($value) : null;
    }
}
