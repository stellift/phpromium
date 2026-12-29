<?php

declare(strict_types=1);

namespace Phpromium\Layout;

final class CollapsedMargin
{
    private float $positive = 0.0;
    private float $negative = 0.0;

    public function __construct(float $margin = 0.0)
    {
        $this->add($margin);
    }

    public function add(float $margin): void
    {
        $this->positive = max($this->positive, $margin);
        $this->negative = min($this->negative, $margin);
    }

    public function merge(self $other): void
    {
        $this->add($other->positive);
        $this->add($other->negative);
    }

    public function value(): float
    {
        return $this->positive + $this->negative;
    }
}
