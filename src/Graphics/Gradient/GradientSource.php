<?php

declare(strict_types=1);

namespace Phpromium\Graphics\Gradient;

use Phpromium\Graphics\PixelSource;

abstract class GradientSource implements PixelSource
{
    /** @var array<int,string> */
    private array $rows = [];

    public function __construct(protected readonly int $width, protected readonly int $height, protected readonly ColorRamp $ramp) {}

    public function width(): int
    {
        return $this->width;
    }

    public function height(): int
    {
        return $this->height;
    }

    public function isOpaque(): bool
    {
        return $this->ramp->isOpaque;
    }

    public function row(int $y): string
    {
        return $this->rows[$y] ??= $this->createRow($y);
    }

    abstract protected function createRow(int $y): string;
}
