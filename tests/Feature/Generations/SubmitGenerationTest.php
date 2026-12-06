<?php

use App\Enums\GenerationStatus;
use App\Generations\Credits;
use App\Generations\GenerationSync;
use App\Jobs\SubmitGeneration;
use App\Models\CreditTransaction;
use App\Models\Generation;
use App\Models\User;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    $this->user = User::factory()->create();
    app(Credits::class)->purchase($this->user, 5_000_000_000);
    $this->generation = Generation::factory()->for($this->user)->create();
});

function runSubmission(Generation $generation, int $attempt = 1): SubmitGeneration
{
    $job = (new SubmitGeneration($generation))->withFakeQueueInteractions();
    $job->job->attempts = $attempt;
    app()->call([$job, 'handle']);

    return $job;
}

test('submits with our id as the idempotency key and metadata', function () {
    Http::fake(['*/generations' => fn (Request $request) => Http::response(pixelforgeObject($this->generation, 'queued', ['id' => 'gen_NEW']), 202)]);

    runSubmission($this->generation)->assertNotReleased();

    Http::assertSent(fn (Request $request) => $request->header('Idempotency-Key')[0] === $this->generation->id
        && $request->header('Authorization')[0] === 'Bearer pf_test_key'
        && $request['metadata'] === ['generation_id' => $this->generation->id, 'user_id' => (string) $this->user->id]
        && ! isset($request['reference_images']));

    expect($this->generation->fresh())
        ->pixelforge_id->toBe('gen_NEW')
        ->status->toBe(GenerationStatus::Queued);
});

test('an overloaded Pixelforge is retried after Retry-After', function () {
    Http::fake(['*/generations' => Http::response(['error' => ['code' => 'overloaded', 'message' => 'Busy']], 503, ['Retry-After' => '2'])]);

    runSubmission($this->generation)->assertReleased(2);

    expect($this->generation->fresh())
        ->status->toBe(GenerationStatus::Queued)
        ->notice->toBe('Pixelforge is overloaded. Retrying shortly.');
});

test('the concurrency limit waits for a free slot, backing off further each time', function () {
    Http::fake(['*/generations' => Http::response(['error' => ['code' => 'concurrency_limit_exceeded', 'message' => 'Too many']], 429, ['Retry-After' => '5'])]);

    runSubmission($this->generation, attempt: 1)->assertReleased(5);
    runSubmission($this->generation, attempt: 4)->assertReleased(16);
    runSubmission($this->generation, attempt: 9)->assertReleased(60);
});

test('after the last attempt it gives up, and the generation is free', function () {
    Http::fake(['*/generations' => Http::response(['error' => ['code' => 'overloaded', 'message' => 'Busy']], 503, ['Retry-After' => '2'])]);

    runSubmission($this->generation, attempt: SubmitGeneration::MAX_ATTEMPTS)->assertNotReleased();

    expect($this->generation->fresh())
        ->status->toBe(GenerationStatus::Failed)
        ->user_cost_nano->toBe(0)
        ->error_message->toContain('gave up');
});

test('a prompt blocked by the content policy fails at once and costs nothing', function () {
    Http::fake(['*/generations' => Http::response(['error' => ['code' => 'content_policy_violation', 'message' => 'Rejected']], 400)]);

    runSubmission($this->generation)->assertNotReleased();

    expect($this->generation->fresh())
        ->status->toBe(GenerationStatus::Failed)
        ->error_code->toBe('content_policy_violation')
        ->user_cost_nano->toBe(0);
});

test('nothing is sent when a webhook already told us about the generation', function () {
    Http::fake();
    $this->generation->update(['pixelforge_id' => 'gen_EARLY', 'status' => GenerationStatus::Processing]);

    runSubmission($this->generation);

    Http::assertNothingSent();
});

test('a late POST answer does not undo a webhook that arrived first', function () {
    $this->generation->update(['pixelforge_id' => 'gen_EARLY']);
    deliverWebhook(webhookEvent('generation.succeeded', pixelforgeObject($this->generation, 'succeeded')));

    app(GenerationSync::class)->apply($this->generation, pixelforgeObject($this->generation, 'queued'));

    expect($this->generation->fresh()->status)->toBe(GenerationStatus::Succeeded);
});

test('if we gave up but Pixelforge had the generation after all, its result wins and is charged once', function () {
    // Every POST timed out, so we never learnt whether Pixelforge created it.
    app(GenerationSync::class)->failBeforeSubmission($this->generation, 'connection_error', 'Pixelforge stayed busy.');

    deliverWebhook(webhookEvent('generation.succeeded', pixelforgeObject($this->generation, 'succeeded', ['id' => 'gen_LATE'])));

    expect($this->generation->fresh())
        ->status->toBe(GenerationStatus::Succeeded)
        ->error_code->toBeNull()
        ->user_cost_nano->toBe(381_887_500)
        ->and(CreditTransaction::where('generation_id', $this->generation->id)->count())->toBe(1);
});
