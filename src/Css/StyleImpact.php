<?php

declare(strict_types=1);

namespace Phpromium\Css;

enum StyleImpact: int
{
    case None = 0;
    case Paint = 1;
    case Layout = 2;

    public function and(self $other): self
    {
        return $this->value >= $other->value ? $this : $other;
    }
}
