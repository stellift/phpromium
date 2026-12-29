<?php

declare(strict_types=1);

namespace Phpromium\Graphics\Emoji;

final class LinearPaint implements PaintSource
{
    private readonly float $directionX;
    private readonly float $directionY;

    /**
     * @param array{int,int} $start
     * @param array{int,int} $end
     * @param array{int,int} $rotation
     */
    public function __construct(private readonly ColorLine $colors, private readonly array $start, array $end, array $rotation)
    {
        $normalX = $rotation[1] - $start[1];
        $normalY = $start[0] - $rotation[0];
        $deltaX = $end[0] - $start[0];
        $deltaY = $end[1] - $start[1];
        $projection = $deltaX * $normalX + $deltaY * $normalY;
        $this->directionX = $projection === 0 ? 0.0 : $normalX / $projection;
        $this->directionY = $projection === 0 ? 0.0 : $normalY / $projection;
    }

    public function colorAt(float $x, float $y): array
    {
        return $this->colors->at(($x - $this->start[0]) * $this->directionX + ($y - $this->start[1]) * $this->directionY);
    }
}
