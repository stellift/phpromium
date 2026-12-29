<?php

declare(strict_types=1);

namespace Phpromium\Shell\Toolbar;

final class Clicks
{
    private const LONGEST_PAUSE = 0.4;
    private const REACH = 5;

    private int $count = 0;
    private float $time = 0;
    /** @var array{int,int} */
    private array $position = [0, 0];

    /** @return int how many clicks came quickly at the same place */
    public function add(int $x, int $y, float $now): int
    {
        $isRepeated = $now - $this->time < self::LONGEST_PAUSE && max(abs($x - $this->position[0]), abs($y - $this->position[1])) <= self::REACH;
        $this->count = $isRepeated ? $this->count + 1 : 1;
        $this->time = $now;
        $this->position = [$x, $y];

        return $this->count;
    }
}
