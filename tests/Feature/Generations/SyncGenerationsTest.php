<?php

use App\Enums\GenerationStatus;
use App\Models\Generation;
use Illuminate\Support\Facades\Http;

test('generations whose webhooks went missing are polled and settled', function () {
    $stale = Generation::factory()->submitted()->create(['updated_at' => now()->subMinutes(5)]);
    $fresh = Generation::factory()->submitted()->create();
    $done = Generation::factory()->submitted()->create(['status' => GenerationStatus::Failed, 'updated_at' => now()->subMinutes(5)]);

    Http::fake(["*/generations/{$stale->pixelforge_id}" => Http::response(pixelforgeObject($stale, 'succeeded'))]);

    $this->artisan('pixelforge:sync')->assertSuccessful();

    expect($stale->fresh())->status->toBe(GenerationStatus::Succeeded)->user_cost_nano->toBe(381_887_500);
    Http::assertSentCount(1);
});
