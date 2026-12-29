<?php

declare(strict_types=1);

namespace Phpromium\Layout\Display;

final readonly class BoxSlice
{
    public function __construct(public float $offset, public float $totalWidth) {}
}
