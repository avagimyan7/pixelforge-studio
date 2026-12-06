<?php

namespace App\Generations;

use App\Enums\GenerationStatus;
use App\Models\Generation;
use App\Pixelforge\PixelforgeClient;
use App\Pixelforge\PixelforgeException;
use App\Support\Money;
use Carbon\CarbonInterface;
use Carbon\CarbonPeriod;
use Illuminate\Database\Query\Builder as QueryBuilder;
use stdClass;

/**
 * What users were charged, what Pixelforge charged us and the profit, per day
 * and per user, checked against Pixelforge's own GET /v1/usage.
 *
 * Like Pixelforge, a generation counts on the UTC day it completed.
 */
class AdminReport
{
    public function __construct(private readonly PixelforgeClient $client) {}

    /** @return array<string, mixed> */
    public function build(CarbonInterface $start, CarbonInterface $end): array
    {
        $ours = $this->billed($start, $end)
            ->selectRaw('DATE(completed_at) as day, COUNT(*) as generations, SUM(user_cost_nano) as charged, SUM(provider_cost_nano) as provider')
            ->groupBy('day')
            ->get()
            ->keyBy('day');

        [$theirs, $usageError] = $this->pixelforgeUsage($start, $end);

        $days = [];

        foreach (CarbonPeriod::create($start, $end) as $date) {
            $day = $date->toDateString();
            $row = $ours->get($day);

            $days[] = $this->line(
                ['date' => $day],
                (int) ($row->generations ?? 0),
                (int) ($row->charged ?? 0),
                (int) ($row->provider ?? 0),
                $theirs === null ? null : ($theirs[$day] ?? ['generations' => 0, 'cost_nano' => 0]),
            );
        }

        $users = $this->billed($start, $end)
            ->join('users', 'users.id', '=', 'generations.user_id')
            ->selectRaw('users.id, users.name, users.email, COUNT(*) as generations, SUM(user_cost_nano) as charged, SUM(provider_cost_nano) as provider')
            ->groupBy('users.id', 'users.name', 'users.email')
            ->orderByDesc('charged')
            ->get()
            ->map(fn (stdClass $row) => $this->line(
                ['user' => ['id' => $row->id, 'name' => $row->name, 'email' => $row->email]],
                (int) $row->generations,
                (int) $row->charged,
                (int) $row->provider,
            ));

        $totals = $this->line(
            [],
            array_sum(array_column($days, 'generations')),
            array_sum(array_column($days, 'charged_nano')),
            array_sum(array_column($days, 'provider_nano')),
            $theirs === null ? null : [
                'generations' => array_sum(array_column($theirs, 'generations')),
                'cost_nano' => array_sum(array_column($theirs, 'cost_nano')),
            ],
        );

        return [
            'start' => $start->toDateString(),
            'end' => $end->toDateString(),
            'days' => array_map($this->withoutNano(...), array_reverse($days)),
            'users' => $users->map($this->withoutNano(...))->all(),
            'totals' => $this->withoutNano($totals),
            'usage_error' => $usageError,
        ];
    }

    /**
     * Generations Pixelforge billed: the succeeded ones, by the day they completed.
     * Plain query rows, since the aggregates aren't Generation attributes.
     */
    private function billed(CarbonInterface $start, CarbonInterface $end): QueryBuilder
    {
        return Generation::query()
            ->where('status', GenerationStatus::Succeeded)
            ->whereBetween('completed_at', [$start->startOfDay(), $end->endOfDay()])
            ->toBase();
    }

    /**
     * GET /v1/usage for the same days, keyed by date.
     *
     * @return array{0: array<string, array{generations: int, cost_nano: int}>|null, 1: string|null}
     */
    private function pixelforgeUsage(CarbonInterface $start, CarbonInterface $end): array
    {
        try {
            $usage = $this->client->usage($start->toDateString(), $end->toDateString());
        } catch (PixelforgeException $e) {
            return [null, $e->getMessage()];
        }

        $days = [];

        foreach ((array) ($usage['data'] ?? []) as $day) {
            $days[(string) $day['date']] = [
                'generations' => (int) $day['generations'],
                'cost_nano' => Money::nanoFromUsd((string) $day['cost_usd']),
            ];
        }

        return [$days, null];
    }

    /**
     * @param  array<string, mixed>  $key
     * @param  array{generations: int, cost_nano: int}|null  $reported
     * @return array<string, mixed>
     */
    private function line(array $key, int $generations, int $charged, int $provider, ?array $reported = null): array
    {
        return [
            ...$key,
            'generations' => $generations,
            'charged_nano' => $charged,
            'provider_nano' => $provider,
            'charged' => Money::toUsd($charged),
            'provider' => Money::toUsd($provider),
            'profit' => Money::toUsd($charged - $provider),
            'pixelforge' => $reported === null ? null : [
                'generations' => $reported['generations'],
                'cost' => Money::toUsd($reported['cost_nano']),
                'matches' => $reported['cost_nano'] === $provider && $reported['generations'] === $generations,
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $line
     * @return array<string, mixed>
     */
    private function withoutNano(array $line): array
    {
        unset($line['charged_nano'], $line['provider_nano']);

        return $line;
    }
}
