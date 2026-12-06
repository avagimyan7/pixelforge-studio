<?php

namespace App\Http\Controllers\Webhooks;

use App\Generations\WebhookHandler;
use App\Http\Controllers\Controller;
use App\Pixelforge\WebhookSignature;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class PixelforgeWebhookController extends Controller
{
    public function __invoke(Request $request, WebhookSignature $signature, WebhookHandler $handler): Response
    {
        // Verify the raw body, before any JSON decoding.
        $payload = $request->getContent();

        if (! $signature->isValid($payload, $request->header('Pixelforge-Signature'))) {
            return response('Invalid Pixelforge signature.', 400);
        }

        $event = json_decode($payload, true);

        if (! is_array($event) || ! isset($event['id'], $event['type'])) {
            return response('Malformed event.', 400);
        }

        $attempt = $request->header('Pixelforge-Delivery-Attempt');
        $handler->handle($event, is_numeric($attempt) ? (int) $attempt : null);

        // A repeat is answered with 2xx too, or Pixelforge would keep retrying it.
        return response()->noContent();
    }
}
