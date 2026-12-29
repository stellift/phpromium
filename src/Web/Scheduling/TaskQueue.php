<?php

declare(strict_types=1);

namespace Phpromium\Web\Scheduling;

use Closure;

final class TaskQueue
{
    private const MINIMUM_INTERVAL = 0.004;

    /** @var array<int,array{float,Closure,?float}> */
    private array $tasks = [];
    private int $lastId = 0;

    public function schedule(Closure $callback, float $delay, bool $isRepeating = false): int
    {
        $delay = max(0, $delay);
        $this->tasks[++$this->lastId] = [microtime(true) + $delay, $callback, $isRepeating ? max(self::MINIMUM_INTERVAL, $delay) : null];

        return $this->lastId;
    }

    public function cancel(int $id): void
    {
        unset($this->tasks[$id]);
    }

    public function timeUntilNext(): ?float
    {
        return $this->tasks === [] ? null : max(0.0, min(array_column($this->tasks, 0)) - microtime(true));
    }

    /** @param Closure(Closure): void $run */
    public function runDue(Closure $run, float $timeSlice): void
    {
        $now = microtime(true);
        $due = array_filter($this->tasks, static fn(array $task) => $task[0] <= $now);
        uasort($due, static fn(array $left, array $right) => $left[0] <=> $right[0]);
        foreach (array_keys($due) as $id) {
            if (!isset($this->tasks[$id])) {
                continue;
            }
            [, $callback, $interval] = $this->tasks[$id];
            if ($interval === null) {
                unset($this->tasks[$id]);
            } else {
                $this->tasks[$id][0] = microtime(true) + $interval;
            }
            $run($callback);
            if (microtime(true) - $now > $timeSlice) {
                return;
            }
        }
    }
}
