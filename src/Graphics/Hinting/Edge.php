<?php

declare(strict_types=1);

namespace Phpromium\Graphics\Hinting;

final class Edge
{
    public int|float $fitted;
    public bool $isRound = false;
    public bool $isDone = false;
    public ?float $zone = null;
    public ?Edge $link = null;
    public ?Edge $serif = null;
    /** @var list<Segment> */
    public array $segments = [];

    public function __construct(public readonly int $position, public readonly int $original, public readonly int $direction)
    {
        $this->fitted = $original;
    }

    public function settle(int|float $fitted): void
    {
        $this->fitted = $fitted;
        $this->isDone = true;
    }
}
