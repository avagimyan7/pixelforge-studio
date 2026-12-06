<?php

namespace App\Generations;

use App\Enums\GenerationStatus;
use App\Jobs\SubmitGeneration;
use App\Models\Generation;
use App\Models\User;
use App\Pixelforge\PricingRepository;
use App\Pricing\CostCalculator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Records a new generation and queues it for Pixelforge.
 *
 * The row is committed before anything is sent, so a webhook that arrives
 * before our POST returns always finds it.
 */
class CreateGeneration
{
    public function __construct(
        private readonly PricingRepository $pricing,
        private readonly CostCalculator $calculator,
        private readonly Credits $credits,
    ) {}

    /**
     * @param  array{prompt: string, size: string, quality: string, reference_images?: list<string>}  $input
     */
    public function handle(User $user, array $input): Generation
    {
        $prices = $this->pricing->current();
        $references = $input['reference_images'] ?? [];
        $estimate = $this->calculator->estimate($prices, $input['prompt'], $input['size'], $input['quality'], $references);

        $generation = DB::transaction(function () use ($user, $input, $references, $estimate, $prices) {
            // Serialise a user's submissions, so two quick clicks can't both spend the same credits.
            User::query()->lockForUpdate()->find($user->id);

            if ($this->credits->available($user) < $estimate->userMaxNano) {
                throw ValidationException::withMessages([
                    'credits' => 'You don\'t have enough credits for this generation. Buy credits to continue.',
                ]);
            }

            return $user->generations()->create([
                'status' => GenerationStatus::Queued,
                'prompt' => $input['prompt'],
                'size' => $input['size'],
                'quality' => $input['quality'],
                'reference_images' => $references,
                'estimate_typical_nano' => $estimate->userTypicalNano,
                'estimate_max_nano' => $estimate->userMaxNano,
                'rates' => $prices->rates,
            ]);
        });

        SubmitGeneration::dispatch($generation);

        return $generation;
    }
}
