<?php

declare(strict_types=1);

namespace Phpromium\Svg\Text;

use Phpromium\Svg\Matrix;

final class Character
{
    public ?float $absoluteX = null;
    public ?float $absoluteY = null;
    public float $offsetX = 0.0;
    public float $offsetY = 0.0;
    public float $rotation = 0.0;
    public float $x = 0.0;
    public float $y = 0.0;
    public float $advance = 0.0;
    public float $stretch = 1.0;
    public bool $isHidden = false;
    public ?PathTrack $track = null;
    public ?float $trackStart = null;

    public function __construct(public readonly string $text, public readonly TextStyle $style) {}

    public function startsChunk(): bool
    {
        return $this->absoluteX !== null || $this->trackStart !== null || $this->absoluteY !== null && $this->track === null;
    }

    public function placement(Matrix $matrix): Matrix
    {
        $placed = $matrix->multiply(Matrix::translation($this->x, $this->y));

        return $this->rotation === 0.0 ? $placed : $placed->multiply(Matrix::rotation($this->rotation));
    }
}
