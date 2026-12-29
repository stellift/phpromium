<?php

declare(strict_types=1);

namespace Phpromium\Graphics;

final class PixelBounds
{
    public function __construct(
        public readonly int $left,
        public readonly int $top,
        public readonly int $right,
        public readonly int $bottom,
    ) {}

    public static function around(float $left, float $top, float $right, float $bottom): self
    {
        return new self((int) floor($left), (int) floor($top), (int) ceil($right), (int) ceil($bottom));
    }

    public function isEmpty(): bool
    {
        return $this->right <= $this->left || $this->bottom <= $this->top;
    }

    public function grownBy(int $distance): self
    {
        return new self($this->left - $distance, $this->top - $distance, $this->right + $distance, $this->bottom + $distance);
    }

    public function intersect(self $other): self
    {
        return new self(
            max($this->left, $other->left),
            max($this->top, $other->top),
            min($this->right, $other->right),
            min($this->bottom, $other->bottom),
        );
    }

    public function overlaps(float $left, float $top, float $right, float $bottom): bool
    {
        return $left < $this->right && $right > $this->left && $top < $this->bottom && $bottom > $this->top;
    }
}
