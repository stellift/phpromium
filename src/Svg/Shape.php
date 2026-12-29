<?php

declare(strict_types=1);

namespace Phpromium\Svg;

final class Shape
{
    /**
     * @param list<list<array{float,float}>> $contours
     * @param list<Coverage> $clips
     */
    public function __construct(
        public readonly array $contours,
        public readonly Paint $paint,
        public readonly float $opacity,
        public readonly bool $isEvenOdd,
        public readonly array $clips,
    ) {}

    public function withPaint(Paint $paint): self
    {
        return new self($this->contours, $paint, $this->opacity, $this->isEvenOdd, $this->clips);
    }
}
