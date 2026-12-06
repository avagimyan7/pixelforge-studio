<?php

use App\Enums\GenerationStatus;
use App\Generations\Credits;
use App\Models\CreditTransaction;
use App\Models\Generation;
use App\Models\User;
use App\Models\WebhookEvent;

beforeEach(function () {
    $this->user = User::factory()->create();
    app(Credits::class)->purchase($this->user, 5_000_000_000);
    $this->generation = Generation::factory()->submitted()->for($this->user)->create();
});

describe('signatures', function () {
    test('a request without a signature is rejected and changes nothing', function () {
        $event = webhookEvent('generation.succeeded', pixelforgeObject($this->generation, 'succeeded'));

        deliverWebhook($event, signature: '')->assertStatus(400);

        expect($this->generation->fresh()->status)->toBe(GenerationStatus::Queued)
            ->and(WebhookEvent::count())->toBe(0);
    });

    test('a body signed with another secret is rejected', function () {
        $event = webhookEvent('generation.succeeded', pixelforgeObject($this->generation, 'succeeded'));
        $forged = 't='.time().',v1='.hash_hmac('sha256', time().'.'.json_encode($event), 'whsec_wrong');

        deliverWebhook($event, signature: $forged)->assertStatus(400);

        expect($this->generation->fresh()->status)->toBe(GenerationStatus::Queued);
    });

    test('an old, replayed signature is rejected', function () {
        $event = webhookEvent('generation.succeeded', pixelforgeObject($this->generation, 'succeeded'));

        deliverWebhook($event, timestamp: time() - 301)->assertStatus(400);

        expect($this->generation->fresh()->status)->toBe(GenerationStatus::Queued);
    });

    test('a ping is accepted', function () {
        deliverWebhook(webhookEvent('ping', []))->assertNoContent();
    });
});

describe('state', function () {
    test('processing moves a queued generation forward', function () {
        deliverWebhook(webhookEvent('generation.processing', pixelforgeObject($this->generation, 'processing')))
            ->assertNoContent();

        expect($this->generation->fresh())
            ->status->toBe(GenerationStatus::Processing)
            ->started_at->not->toBeNull();
    });

    test('succeeded records the exact cost and charges it once', function () {
        deliverWebhook(webhookEvent('generation.succeeded', pixelforgeObject($this->generation, 'succeeded')))
            ->assertNoContent();

        $generation = $this->generation->fresh();

        expect($generation->status)->toBe(GenerationStatus::Succeeded)
            ->and($generation->provider_cost_nano)->toBe(305_510_000)
            ->and($generation->user_cost_nano)->toBe(381_887_500)
            ->and($generation->image_url)->toStartWith('https://pixelforge.promptedit.dev/images/')
            ->and($generation->completed_at->toIso8601ZuluString())->toBe('2026-11-04T14:03:29Z')
            ->and(app(Credits::class)->balance($this->user))->toBe(5_000_000_000 - 381_887_500);
    });

    test('failed generations are free', function () {
        deliverWebhook(webhookEvent('generation.failed', pixelforgeObject($this->generation, 'failed')));

        $generation = $this->generation->fresh();

        expect($generation->status)->toBe(GenerationStatus::Failed)
            ->and($generation->user_cost_nano)->toBe(0)
            ->and($generation->provider_cost_nano)->toBe(0)
            ->and($generation->error_code)->toBe('generation_failed')
            ->and(CreditTransaction::where('type', 'charge')->count())->toBe(0)
            ->and(app(Credits::class)->balance($this->user))->toBe(5_000_000_000);
    });

    test('a webhook that beats our POST answer finds the generation by its metadata', function () {
        $generation = Generation::factory()->for($this->user)->create(); // no pixelforge_id yet

        deliverWebhook(webhookEvent('generation.processing', pixelforgeObject($generation, 'processing', ['id' => 'gen_EARLY'])));

        expect($generation->fresh())
            ->pixelforge_id->toBe('gen_EARLY')
            ->status->toBe(GenerationStatus::Processing);
    });

    test('an event for a generation we do not know is acknowledged and ignored', function () {
        $stranger = Generation::factory()->make(['id' => '01JUNKNOWN0000000000000000', 'pixelforge_id' => 'gen_UNKNOWN']);

        deliverWebhook(webhookEvent('generation.succeeded', pixelforgeObject($stranger, 'succeeded')))
            ->assertNoContent();

        expect(CreditTransaction::where('type', 'charge')->count())->toBe(0);
    });
});

describe('idempotency', function () {
    test('the same event delivered twice is recorded and charged once', function () {
        $event = webhookEvent('generation.succeeded', pixelforgeObject($this->generation, 'succeeded'));

        deliverWebhook($event)->assertNoContent();
        deliverWebhook($event)->assertNoContent();

        expect(WebhookEvent::where('event_id', $event['id'])->count())->toBe(1)
            ->and(CreditTransaction::where('generation_id', $this->generation->id)->count())->toBe(1)
            ->and(app(Credits::class)->balance($this->user))->toBe(5_000_000_000 - 381_887_500);
    });

    test('two different succeeded events for one generation still charge once', function () {
        $object = pixelforgeObject($this->generation, 'succeeded');

        deliverWebhook(webhookEvent('generation.succeeded', $object));
        deliverWebhook(webhookEvent('generation.succeeded', $object));

        expect(CreditTransaction::where('generation_id', $this->generation->id)->count())->toBe(1);
    });

    test('a late processing event never moves a succeeded generation back', function () {
        deliverWebhook(webhookEvent('generation.succeeded', pixelforgeObject($this->generation, 'succeeded')));
        deliverWebhook(webhookEvent('generation.processing', pixelforgeObject($this->generation, 'processing')));

        expect($this->generation->fresh())
            ->status->toBe(GenerationStatus::Succeeded)
            ->user_cost_nano->toBe(381_887_500);
    });

    test('succeeded arriving before processing lands in the same final state', function () {
        deliverWebhook(webhookEvent('generation.succeeded', pixelforgeObject($this->generation, 'succeeded')));
        deliverWebhook(webhookEvent('generation.processing', pixelforgeObject($this->generation, 'processing')));
        deliverWebhook(webhookEvent('generation.succeeded', pixelforgeObject($this->generation, 'succeeded')));

        expect($this->generation->fresh()->status)->toBe(GenerationStatus::Succeeded)
            ->and(CreditTransaction::where('generation_id', $this->generation->id)->count())->toBe(1);
    });

    test('a failed generation stays failed and free whatever arrives later', function () {
        deliverWebhook(webhookEvent('generation.failed', pixelforgeObject($this->generation, 'failed')));
        deliverWebhook(webhookEvent('generation.succeeded', pixelforgeObject($this->generation, 'succeeded')));

        expect($this->generation->fresh())
            ->status->toBe(GenerationStatus::Failed)
            ->user_cost_nano->toBe(0);
    });
});
