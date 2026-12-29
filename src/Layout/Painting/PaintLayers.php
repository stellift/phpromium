<?php

declare(strict_types=1);

namespace Phpromium\Layout\Painting;

final class PaintLayers
{
    /** @var array<int,list<PaintGroup>> */
    private array $levels = [];

    public function add(int $level, PaintGroup $group): void
    {
        $this->levels[$level][] = $group;
    }

    public function clear(): void
    {
        $this->levels = [];
    }

    /** @return iterable<PaintGroup> */
    public function below(): iterable
    {
        ksort($this->levels);
        foreach ($this->levels as $level => $groups) {
            if ($level < 0) {
                yield from $groups;
            }
        }
    }

    /** @return iterable<PaintGroup> */
    public function above(): iterable
    {
        foreach ($this->levels as $level => $groups) {
            if ($level >= 0) {
                yield from $groups;
            }
        }
    }
}
