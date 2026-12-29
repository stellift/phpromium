<?php

declare(strict_types=1);

namespace Phpromium\Shell\Motion;

final class Transition
{
    public function __construct(
        private readonly float $from,
        public readonly float $to,
        private readonly float $start,
        private readonly float $duration,
    ) {}

    public function valueAt(float $time): float
    {
        $progress = $this->duration <= 0 ? 1.0 : max(0.0, min(1.0, ($time - $this->start) / $this->duration));

        return $this->to + ($this->from - $this->to) * (1 - $progress) ** 3;
    }

    public function isOver(float $time): bool
    {
        return $time >= $this->start + $this->duration;
    }
}
