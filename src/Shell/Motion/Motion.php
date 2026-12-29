<?php

declare(strict_types=1);

namespace Phpromium\Shell\Motion;

use Closure;

final class Motion
{
    public const FAST = 0.12;
    public const NORMAL = 0.18;
    public const SLOW = 0.22;

    /** @var array<string,float> */
    private array $settled = [];
    /** @var array<string,Transition> */
    private array $transitions = [];
    private readonly Closure $clock;

    /** @param ?Closure(): float $clock */
    public function __construct(public readonly bool $isEnabled = true, ?Closure $clock = null)
    {
        $this->clock = $clock ?? static fn(): float => microtime(true);
    }

    public function now(): float
    {
        return ($this->clock)();
    }

    public function animate(string $name, float $to, float $duration = self::NORMAL, ?float $from = null): void
    {
        $from ??= $this->value($name);
        if (($this->transitions[$name] ?? null)?->to === $to) {
            return;
        }
        if ($from === $to || !$this->isEnabled) {
            $this->place($name, $to);
            return;
        }
        $this->transitions[$name] = new Transition($from, $to, $this->now(), $duration);
    }

    public function place(string $name, float $value): void
    {
        unset($this->transitions[$name]);
        $this->settled[$name] = $value;
    }

    public function forget(string $name): void
    {
        unset($this->transitions[$name], $this->settled[$name]);
    }

    public function value(string $name, float $default = 0.0): float
    {
        return ($this->transitions[$name] ?? null)?->valueAt($this->now()) ?? $this->settled[$name] ?? $default;
    }

    public function isMoving(string $name = ''): bool
    {
        return $name === '' ? $this->transitions !== [] : isset($this->transitions[$name]);
    }

    /** @return list<string> names whose value differs from the previous frame */
    public function advance(): array
    {
        $now = $this->now();
        $names = array_keys($this->transitions);
        foreach ($this->transitions as $name => $transition) {
            if ($transition->isOver($now)) {
                $this->place($name, $transition->to);
            }
        }

        return $names;
    }
}
