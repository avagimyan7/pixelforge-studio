<?php

namespace App\Pixelforge;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * A thin wrapper over the Pixelforge REST API. It returns decoded JSON and
 * turns every error answer into a PixelforgeException; retrying is up to the caller.
 */
class PixelforgeClient
{
    public function __construct(
        private readonly string $baseUrl,
        private readonly ?string $apiKey,
    ) {}

    /** @return array<string, mixed> GET /v1/pricing (no authentication needed) */
    public function pricing(): array
    {
        return $this->send(fn () => Http::baseUrl($this->baseUrl)->acceptJson()->timeout(10)->get('pricing'));
    }

    /**
     * @param  array<string, mixed>  $parameters
     * @return array<string, mixed> the generation object
     */
    public function createGeneration(array $parameters, string $idempotencyKey): array
    {
        return $this->send(fn () => $this->request()
            ->withHeaders(['Idempotency-Key' => $idempotencyKey])
            ->post('generations', $parameters));
    }

    /** @return array<string, mixed> the generation object */
    public function generation(string $pixelforgeId): array
    {
        return $this->send(fn () => $this->request()->get("generations/{$pixelforgeId}"));
    }

    /** @return array<string, mixed> GET /v1/usage for the key we call it with */
    public function usage(string $startDate, string $endDate): array
    {
        return $this->send(fn () => $this->request()->get('usage', [
            'start_date' => $startDate,
            'end_date' => $endDate,
        ]));
    }

    private function request(): PendingRequest
    {
        return Http::baseUrl($this->baseUrl)
            ->withToken((string) $this->apiKey)
            ->acceptJson()
            ->asJson()
            ->connectTimeout(5)
            ->timeout(15);
    }

    /**
     * @param  callable(): Response  $call
     * @return array<string, mixed>
     */
    private function send(callable $call): array
    {
        try {
            $response = $call();
        } catch (ConnectionException $e) {
            throw PixelforgeException::connectionFailed($e->getMessage());
        }

        if ($response->successful()) {
            return (array) $response->json();
        }

        $retryAfter = $response->header('Retry-After');

        throw new PixelforgeException(
            errorCode: (string) $response->json('error.code', 'http_'.$response->status()),
            message: (string) $response->json('error.message', 'Pixelforge answered with HTTP '.$response->status().'.'),
            status: $response->status(),
            retryAfter: is_numeric($retryAfter) ? (int) $retryAfter : null,
        );
    }
}
