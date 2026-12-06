<?php

use App\Models\Generation;
use App\Pixelforge\WebhookSignature;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

const TEST_WEBHOOK_SECRET = 'whsec_test_secret';

/**
 * The GET /v1/pricing payload, as documented.
 *
 * @return array<string, mixed>
 */
function pricingPayload(): array
{
    return [
        'object' => 'pricing',
        'currency' => 'usd',
        'unit' => 'per_1m_tokens',
        'rates' => [
            'input_text_tokens' => '5.00',
            'input_image_tokens' => '10.00',
            'output_tokens' => '40.00',
            'reasoning_tokens' => '12.50',
        ],
        'tokens' => [
            'characters_per_text_token' => 4,
            'text_token_variance' => 0.15,
            'per_reference_image' => 765,
            'output' => [
                'low' => ['1024x1024' => 280, '1536x1024' => 420, '1024x1536' => 420],
                'medium' => ['1024x1024' => 1100, '1536x1024' => 1650, '1024x1536' => 1650],
                'high' => ['1024x1024' => 4300, '1536x1024' => 6450, '1024x1536' => 6450],
            ],
            'reasoning' => [
                'low' => ['min' => 0, 'max' => 500],
                'medium' => ['min' => 200, 'max' => 2000],
                'high' => ['min' => 1000, 'max' => 8000],
            ],
        ],
    ];
}

/**
 * A Pixelforge generation object for one of our generations, in the given status.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function pixelforgeObject(Generation $generation, string $status, array $overrides = []): array
{
    $object = [
        'id' => $generation->pixelforge_id ?? 'gen_01JC2Z8Q4N6V0M3H7X5T9R2B1K',
        'object' => 'generation',
        'status' => $status,
        'prompt' => $generation->prompt,
        'size' => $generation->size,
        'quality' => $generation->quality,
        'reference_images' => $generation->reference_images,
        'metadata' => ['generation_id' => $generation->id, 'user_id' => (string) $generation->user_id],
        'image_url' => null,
        'image_url_expires_at' => null,
        'usage' => null,
        'rates' => pricingPayload()['rates'],
        'error' => null,
        'created_at' => '2026-11-04T14:03:11Z',
        'started_at' => $status === 'queued' ? null : '2026-11-04T14:03:13Z',
        'completed_at' => null,
    ];

    if ($status === 'succeeded') {
        $object['image_url'] = 'https://pixelforge.promptedit.dev/images/'.$object['id'].'.png?expires=1&signature=x';
        $object['image_url_expires_at'] = now()->addDay()->toIso8601ZuluString();
        // The documented example: $0.305510000 at Pixelforge, $0.381887500 with our 25%.
        $object['usage'] = [
            'input_text_tokens' => 12,
            'input_image_tokens' => 765,
            'output_tokens' => 6450,
            'reasoning_tokens' => 3184,
            'total_tokens' => 10411,
        ];
        $object['completed_at'] = '2026-11-04T14:03:29Z';
    }

    if ($status === 'failed') {
        $object['error'] = ['code' => 'generation_failed', 'message' => 'The model could not produce an image for this prompt.'];
        $object['completed_at'] = '2026-11-04T14:03:29Z';
    }

    return array_replace($object, $overrides);
}

/**
 * @param  array<string, mixed>  $object
 * @return array<string, mixed>
 */
function webhookEvent(string $type, array $object, ?string $eventId = null): array
{
    return [
        'id' => $eventId ?? 'evt_'.Str::upper(Str::random(26)),
        'object' => 'event',
        'type' => $type,
        'created_at' => '2026-11-04T14:03:29Z',
        'data' => ['object' => $object],
    ];
}

/**
 * Deliver a webhook the way Pixelforge does: the raw JSON body, signed.
 *
 * @param  array<string, mixed>  $event
 */
function deliverWebhook(array $event, ?int $timestamp = null, ?string $signature = null): TestResponse
{
    $body = json_encode($event);
    $timestamp ??= time();
    $signature ??= (new WebhookSignature(TEST_WEBHOOK_SECRET))->header($body, $timestamp);

    return test()->call('POST', '/webhooks/pixelforge', server: [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_PIXELFORGE_SIGNATURE' => $signature,
        'HTTP_PIXELFORGE_EVENT_ID' => $event['id'],
        'HTTP_PIXELFORGE_DELIVERY_ATTEMPT' => '1',
    ], content: $body);
}

function fakePixelforgePricing(): void
{
    Http::fake(['pixelforge.promptedit.dev/v1/pricing' => Http::response(pricingPayload())]);
}
