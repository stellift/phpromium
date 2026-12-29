<?php

declare(strict_types=1);

namespace Phpromium\Graphics\Hinting;

final class Segment
{
    private const WORST_SCORE = 32000.0;

    public int $last;
    public int $position = 0;
    public int|float $minimum;
    public int|float $maximum;
    public bool $isRound = false;
    public ?Segment $link = null;
    public ?Segment $serif = null;
    public ?Edge $edge = null;
    public float $score = self::WORST_SCORE;

    public function __construct(public readonly int $direction, public readonly int $first, int|float $coordinate)
    {
        $this->last = $first;
        $this->minimum = $this->maximum = $coordinate;
    }
}
