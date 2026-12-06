<?php

namespace App\Console\Commands;

use App\Generations\GenerationSync;
use App\Models\Generation;
use App\Pixelforge\PixelforgeClient;
use App\Pixelforge\PixelforgeException;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Webhook delivery isn't guaranteed, so unfinished generations that haven't
 * changed for a while are polled. Runs every minute from the scheduler.
 */
#[Signature('pixelforge:sync {--stale=60 : Seconds without news before a generation is polled}')]
#[Description('Poll Pixelforge for generations whose webhooks have not arrived')]
class SyncGenerations extends Command
{
    public function handle(PixelforgeClient $client, GenerationSync $sync): int
    {
        $stale = Generation::query()
            ->inFlight()
            ->whereNotNull('pixelforge_id')
            ->where('updated_at', '<=', now()->subSeconds((int) $this->option('stale')))
            ->oldest('updated_at')
            ->limit(20)
            ->get();

        foreach ($stale as $generation) {
            try {
                $object = $client->generation((string) $generation->pixelforge_id);
            } catch (PixelforgeException $e) {
                $this->warn("{$generation->id}: {$e->errorCode}");

                continue;
            }

            $generation = $sync->apply($generation, $object);
            $generation->touch();
            $this->line("{$generation->id}: {$generation->status->value}");
        }

        return self::SUCCESS;
    }
}
