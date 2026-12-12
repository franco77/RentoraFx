<?php

namespace App\Services;

use App\Models\AutomationRun;

class AutomationRunMonitor
{
    /**
     * @template TResult of array
     *
     * @param  callable(): TResult  $operation
     * @return TResult
     */
    public function record(string $task, callable $operation): array
    {
        $startedAt = now();

        try {
            $summary = $operation();
            AutomationRun::query()->create([
                'task' => $task,
                'status' => 'completed',
                'summary' => $summary,
                'started_at' => $startedAt,
                'finished_at' => now(),
            ]);

            return $summary;
        } catch (\Throwable $exception) {
            AutomationRun::query()->create([
                'task' => $task,
                'status' => 'failed',
                'summary' => ['error_type' => class_basename($exception)],
                'started_at' => $startedAt,
                'finished_at' => now(),
            ]);

            throw $exception;
        }
    }

    /**
     * A compact, non-sensitive operational status for the settings screen.
     * Individual task totals remain server-side to avoid cross-organization exposure.
     *
     * @return array{rent_processing: array<string, mixed>|null, notification_dispatch: array<string, mixed>|null, electronic_invoicing: array<string, mixed>|null}
     */
    public function latest(): array
    {
        return collect(['rent_processing', 'notification_dispatch', 'electronic_invoicing'])
            ->mapWithKeys(function (string $task): array {
                $run = AutomationRun::query()->where('task', $task)->latest('started_at')->first();

                return [$task => $run ? [
                    'status' => $run->status,
                    'started_at' => $run->started_at?->toIso8601String(),
                    'finished_at' => $run->finished_at?->toIso8601String(),
                ] : null];
            })
            ->all();
    }
}
