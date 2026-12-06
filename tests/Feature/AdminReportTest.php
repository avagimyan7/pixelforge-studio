<?php

use App\Enums\GenerationStatus;
use App\Models\Generation;
use App\Models\User;
use Illuminate\Support\Facades\Http;

function usageDay(string $date, int $generations, string $cost): array
{
    return ['date' => $date, 'generations' => $generations, 'input_text_tokens' => 0, 'input_image_tokens' => 0,
        'output_tokens' => 0, 'reasoning_tokens' => 0, 'cost_usd' => $cost];
}

beforeEach(function () {
    $this->alice = User::factory()->create(['name' => 'Alice']);
    $this->bob = User::factory()->create(['name' => 'Bob']);

    $succeeded = ['status' => GenerationStatus::Succeeded, 'pixelforge_id' => null];
    Generation::factory()->for($this->alice)->create([...$succeeded, 'provider_cost_nano' => 305_510_000, 'user_cost_nano' => 381_887_500, 'completed_at' => '2026-11-04 14:03:29']);
    // Created one day, billed on the day it completed.
    Generation::factory()->for($this->bob)->create([...$succeeded, 'provider_cost_nano' => 11_200_000, 'user_cost_nano' => 14_000_000, 'created_at' => '2026-11-04 23:59:50', 'completed_at' => '2026-11-05 00:00:20']);
    // Failures and unfinished generations cost nothing and aren't counted.
    Generation::factory()->for($this->bob)->create(['status' => GenerationStatus::Failed, 'provider_cost_nano' => 0, 'user_cost_nano' => 0, 'completed_at' => '2026-11-05 10:00:00']);
    Generation::factory()->for($this->bob)->create(['status' => GenerationStatus::Processing]);
});

test('daily provider costs are reconciled against Pixelforge usage', function () {
    Http::fake(['*/usage*' => Http::response(['object' => 'usage', 'data' => [
        usageDay('2026-11-04', 1, '0.305510000'),
        usageDay('2026-11-05', 1, '0.011200001'), // one nanodollar off
    ]])]);

    $this->actingAs($this->alice)
        ->get('/admin/report?start=2026-11-04&end=2026-11-05')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('admin/Report')
            ->where('days.1.date', '2026-11-04')
            ->where('days.1.charged', '0.381887500')
            ->where('days.1.provider', '0.305510000')
            ->where('days.1.profit', '0.076377500')
            ->where('days.1.pixelforge.matches', true)
            ->where('days.0.date', '2026-11-05')
            ->where('days.0.generations', 1)
            ->where('days.0.pixelforge.matches', false)
            ->where('users.0.user.name', 'Alice')
            ->where('users.1.provider', '0.011200000')
            ->where('totals.charged', '0.395887500')
            ->where('totals.profit', '0.079177500')
        );

    Http::assertSent(fn ($request) => str_contains($request->url(), 'start_date=2026-11-04&end_date=2026-11-05'));
});

test('the report still renders when Pixelforge usage is unavailable', function () {
    Http::fake(['*/usage*' => Http::response(['error' => ['code' => 'overloaded', 'message' => 'Busy']], 503)]);

    $this->actingAs($this->alice)
        ->get('/admin/report?start=2026-11-04&end=2026-11-05')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('usage_error', 'Busy')->where('days.1.pixelforge', null));
});

test('only listed admins see the report when ADMIN_EMAILS is set', function () {
    config(['app.admin_emails' => 'ops@example.com']);

    $this->actingAs($this->alice)->get('/admin/report')->assertForbidden();
});
