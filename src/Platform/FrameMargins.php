<?php

declare(strict_types=1);

namespace Phpromium\Platform;

final class FrameMargins
{
    public function __construct(public readonly int $left = 0, public readonly int $right = 0, public readonly int $top = 0, public readonly int $bottom = 0) {}

    public static function forShadow(): self
    {
        return new self(30, 30, 24, 38);
    }

    public function isEmpty(): bool
    {
        return $this->across() + $this->upright() === 0;
    }

    public function across(): int
    {
        return $this->left + $this->right;
    }

    public function upright(): int
    {
        return $this->top + $this->bottom;
    }
}
