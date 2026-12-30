<?php

declare(strict_types=1);

namespace Phpromium\Web\Scheduling;

use Phpromium\Js\Runtime\JsFunction;
use Phpromium\Web\ScriptHost;

final class FrameScheduler
{
    private const INTERVAL = 0.016;
    private const OBSERVER_COST_FACTOR = 3;

    /** @var array<int,JsFunction> */
    private array $callbacks = [];
    private int $lastId = 0;
    private ?int $task = null;
    private float $scheduledTime = 0;
    private bool $hasStaleObservers = false;
    private float $nextObservation = 0;

    public function __construct(private readonly ScriptHost $host) {}

    public function request(JsFunction $callback): int
    {
        $this->callbacks[++$this->lastId] = $callback;
        $this->scheduleFrame(self::INTERVAL);

        return $this->lastId;
    }

    public function cancel(int $id): void
    {
        unset($this->callbacks[$id]);
    }

    public function schedule(): void
    {
        $this->hasStaleObservers = true;
        $this->scheduleFrame(max(self::INTERVAL, $this->nextObservation - microtime(true)));
    }

    private function scheduleFrame(float $delay): void
    {
        $time = microtime(true) + $delay;
        if ($this->task !== null && $this->scheduledTime <= $time) {
            return;
        }
        if ($this->task !== null) {
            $this->host->tasks->cancel($this->task);
        }
        $this->scheduledTime = $time;
        $this->task = $this->host->tasks->scheduleFrame($this->run(...), $delay);
    }

    private function run(): void
    {
        $this->task = null;
        [$callbacks, $this->callbacks] = [$this->callbacks, []];
        $time = $this->host->now();
        foreach ($callbacks as $callback) {
            $this->host->guard(fn() => $callback->call($this->host->engine->realm->global, [$time]));
        }
        $this->updateObservers();
    }

    private function updateObservers(): void
    {
        $start = microtime(true);
        if (!$this->hasStaleObservers || !$this->host->renderingObservers->isActive()) {
            return;
        }
        if ($start < $this->nextObservation) {
            $this->schedule();
            return;
        }
        $this->hasStaleObservers = false;
        $this->host->guard($this->host->renderingObservers->update(...));
        $end = microtime(true);
        $this->nextObservation = $end + ($end - $start) * self::OBSERVER_COST_FACTOR;
    }
}
