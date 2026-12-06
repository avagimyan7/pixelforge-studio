<?php

use App\Enums\GenerationStatus;
use App\Generations\Credits;
use App\Jobs\SubmitGeneration;
use App\Models\Generation;
use App\Models\User;
use App\Support\Money;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    fakePixelforgePricing();
    Queue::fake();
    $this->user = User::factory()->create();
});

test('guests cannot generate', function () {
    $this->post('/generations', [])->assertRedirect('/login');
});

test('the estimate shows the typical and the highest possible price before submitting', function () {
    $this->actingAs($this->user)
        ->postJson('/generations/estimate', [
            'prompt' => str_repeat('a', 400),
            'size' => '1536x1024',
            'quality' => 'high',
            'reference_images' => ['https://example.com/1.png', 'https://example.com/2.png'],
        ])
        ->assertOk()
        // The docs' worked example: at most $0.373875 at Pixelforge, plus 25%.
        ->assertJsonPath('max.exact', '0.467343750')
        ->assertJsonPath('tokens.input_text', ['typical' => 100, 'max' => 115])
        ->assertJsonPath('tokens.input_image', 1530)
        ->assertJsonPath('tokens.output', 6450);
});

test('a generation is recorded with its estimate and queued for Pixelforge', function () {
    app(Credits::class)->purchase($this->user, 5_000_000_000);

    $this->actingAs($this->user)
        ->post('/generations', [
            'prompt' => 'A lighthouse on a cliff at dawn',
            'size' => '1024x1024',
            'quality' => 'low',
            'reference_images' => ['https://example.com/style.png'],
        ])
        ->assertRedirect('/history');

    $generation = Generation::sole();

    expect($generation)
        ->status->toBe(GenerationStatus::Queued)
        ->reference_images->toBe(['https://example.com/style.png'])
        ->estimate_max_nano->toBeGreaterThan($generation->estimate_typical_nano);

    Queue::assertPushed(SubmitGeneration::class, fn ($job) => $job->generation->is($generation));
});

test('invalid parameters are rejected before reaching Pixelforge', function (array $input, string $field) {
    app(Credits::class)->purchase($this->user, 5_000_000_000);

    $this->actingAs($this->user)
        ->post('/generations', [...['prompt' => 'A cat', 'size' => '1024x1024', 'quality' => 'low'], ...$input])
        ->assertSessionHasErrors($field);

    expect(Generation::count())->toBe(0);
})->with([
    'unknown size' => [['size' => '512x512'], 'size'],
    'unknown quality' => [['quality' => 'ultra'], 'quality'],
    'prompt too long' => [['prompt' => str_repeat('a', 4001)], 'prompt'],
    'five references' => [['reference_images' => array_fill(0, 5, 'https://example.com/a.png')], 'reference_images'],
    'not an http url' => [['reference_images' => ['ftp://example.com/a.png']], 'reference_images.0'],
]);

test('a user who cannot afford the highest possible price is blocked', function () {
    app(Credits::class)->purchase($this->user, 10_000_000); // $0.01

    $this->actingAs($this->user)
        ->post('/generations', ['prompt' => 'A cat', 'size' => '1024x1024', 'quality' => 'high'])
        ->assertSessionHasErrors('credits');

    expect(Generation::count())->toBe(0);
    Queue::assertNothingPushed();
});

test('credits held by unfinished generations cannot be spent twice', function () {
    $input = ['prompt' => 'A cat', 'size' => '1024x1024', 'quality' => 'high'];
    $max = Money::nanoFromUsd($this->actingAs($this->user)->postJson('/generations/estimate', $input)->json('max.exact'));

    // Enough for one generation at its most expensive, not two.
    app(Credits::class)->purchase($this->user, $max + $max - 1);

    $this->actingAs($this->user)->post('/generations', $input)->assertSessionHasNoErrors();
    $this->actingAs($this->user)->post('/generations', $input)->assertSessionHasErrors('credits');

    expect(Generation::count())->toBe(1);
});

test('buying credits adds them to the balance', function () {
    $this->actingAs($this->user)->post('/credits', ['amount' => 10])->assertRedirect();
    $this->actingAs($this->user)->post('/credits', ['amount' => 7])->assertSessionHasErrors('amount');

    expect(app(Credits::class)->balance($this->user))->toBe(10_000_000_000);
});

test('the pages render', function (string $url) {
    Http::fake(['*/usage*' => Http::response(['object' => 'usage', 'data' => []])]);

    $this->actingAs($this->user)->get($url)->assertOk();
})->with(['/generate', '/history', '/credits', '/admin/report']);
