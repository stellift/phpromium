<?php

declare(strict_types=1);

namespace Phpromium\Graphics;

interface PixelSource
{
    public function width(): int;

    public function height(): int;

    public function isOpaque(): bool;

    public function row(int $y): string;
}
