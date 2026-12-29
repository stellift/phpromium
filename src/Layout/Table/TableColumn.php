<?php

declare(strict_types=1);

namespace Phpromium\Layout\Table;

final class TableColumn
{
    public float $minimum = 0.0;
    public float $maximum = 0.0;
    public ?float $percentage = null;
    public bool $isFixed = false;

    public function encompass(float $minimum, float $maximum, ?float $percentage, bool $isFixed): void
    {
        $this->minimum = max($this->minimum, $minimum);
        $this->maximum = max($this->maximum, $this->isFixed && !$isFixed ? $minimum : $maximum);
        $this->percentage = $percentage === null ? $this->percentage : max($this->percentage ?? 0.0, $percentage);
        $this->isFixed = $this->isFixed || $isFixed;
    }

    public function isElastic(): bool
    {
        return !$this->isFixed && $this->percentage === null;
    }
}
