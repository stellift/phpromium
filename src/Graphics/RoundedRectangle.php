<?php

declare(strict_types=1);

namespace Phpromium\Graphics;

final class RoundedRectangle
{
    public const TOP_LEFT = 0;
    public const TOP_RIGHT = 1;
    public const BOTTOM_RIGHT = 2;
    public const BOTTOM_LEFT = 3;
    private const NEGLIGIBLE_RADIUS = 0.3;
    private const START_ANGLES = [M_PI, 1.5 * M_PI, 0.0, 0.5 * M_PI];

    public readonly bool $isRounded;

    /** @param array{array{float,float},array{float,float},array{float,float},array{float,float}} $radii */
    public function __construct(
        public readonly float $left,
        public readonly float $top,
        public readonly float $right,
        public readonly float $bottom,
        public readonly array $radii = [[0.0, 0.0], [0.0, 0.0], [0.0, 0.0], [0.0, 0.0]],
    ) {
        $isRounded = false;
        foreach ($radii as [$horizontal, $vertical]) {
            $isRounded = $isRounded || min($horizontal, $vertical) > self::NEGLIGIBLE_RADIUS;
        }
        $this->isRounded = $isRounded;
    }

    /** @param array{float,float,float,float} $radii */
    public static function withCircularCorners(float $left, float $top, float $right, float $bottom, array $radii): self
    {
        return self::fitted($left, $top, $right, $bottom, array_map(static fn(float $radius) => [$radius, $radius], $radii));
    }

    /** @param list<array{float,float}> $radii */
    public static function fitted(float $left, float $top, float $right, float $bottom, array $radii): self
    {
        $scale = 1.0;
        foreach ([[0, 1, 0, $right - $left], [3, 2, 0, $right - $left], [0, 3, 1, $bottom - $top], [1, 2, 1, $bottom - $top]] as [$first, $second, $axis, $available]) {
            $needed = $radii[$first][$axis] + $radii[$second][$axis];
            $scale = $needed > $available ? min($scale, max(0, $available) / $needed) : $scale;
        }
        if ($scale < 1) {
            $radii = array_map(static fn(array $radius) => [$radius[0] * $scale, $radius[1] * $scale], $radii);
        }

        return new self($left, $top, $right, $bottom, $radii);
    }

    public function transformedBy(AffineTransform $transform): self
    {
        [$left, $top, $right, $bottom] = $transform->boundsOf($this->left, $this->top, $this->right, $this->bottom);
        $radii = array_map(static fn(array $radius) => [$radius[0] * abs($transform->a), $radius[1] * abs($transform->d)], $this->radii);

        return new self(round($left), round($top), round($right), round($bottom), $radii);
    }

    public function inset(float $top, float $right, float $bottom, float $left): self
    {
        $shrink = static fn(array $radius, float $horizontal, float $vertical) => $radius[0] <= 0 || $radius[1] <= 0
            ? [0.0, 0.0]
            : [max(0.0, $radius[0] - $horizontal), max(0.0, $radius[1] - $vertical)];
        $newLeft = $this->left + $left;
        $newTop = $this->top + $top;

        return self::fitted($newLeft, $newTop, max($newLeft, $this->right - $right), max($newTop, $this->bottom - $bottom), [
            $shrink($this->radii[self::TOP_LEFT], $left, $top),
            $shrink($this->radii[self::TOP_RIGHT], $right, $top),
            $shrink($this->radii[self::BOTTOM_RIGHT], $right, $bottom),
            $shrink($this->radii[self::BOTTOM_LEFT], $left, $bottom),
        ]);
    }

    public function movedBy(float $x, float $y): self
    {
        return new self($this->left + $x, $this->top + $y, $this->right + $x, $this->bottom + $y, $this->radii);
    }

    public function width(): float
    {
        return $this->right - $this->left;
    }

    public function height(): float
    {
        return $this->bottom - $this->top;
    }

    public function topBand(): float
    {
        return max($this->radii[self::TOP_LEFT][1], $this->radii[self::TOP_RIGHT][1]);
    }

    public function bottomBand(): float
    {
        return max($this->radii[self::BOTTOM_LEFT][1], $this->radii[self::BOTTOM_RIGHT][1]);
    }

    /** @return list<array{float,float}> */
    public function contour(): array
    {
        return [
            ...$this->arc(self::TOP_LEFT),
            ...$this->arc(self::TOP_RIGHT),
            ...$this->arc(self::BOTTOM_RIGHT),
            ...$this->arc(self::BOTTOM_LEFT),
        ];
    }

    /** @return list<array{float,float}> */
    public function arc(int $corner, float $from = 0.0, float $to = 1.0): array
    {
        [$horizontal, $vertical] = $this->radii[$corner];
        [$x, $y] = $this->corner($corner);
        if ($horizontal <= 0 || $vertical <= 0) {
            return [[$x, $y]];
        }
        $centerX = $corner === self::TOP_LEFT || $corner === self::BOTTOM_LEFT ? $x + $horizontal : $x - $horizontal;
        $centerY = $corner === self::TOP_LEFT || $corner === self::TOP_RIGHT ? $y + $vertical : $y - $vertical;
        $steps = max(3, (int) ceil(($to - $from) * 3 * sqrt(max($horizontal, $vertical))));
        $points = [];
        for ($step = 0; $step <= $steps; $step++) {
            $angle = self::START_ANGLES[$corner] + ($from + ($to - $from) * $step / $steps) * M_PI_2;
            $points[] = [$centerX + $horizontal * cos($angle), $centerY + $vertical * sin($angle)];
        }

        return $points;
    }

    /** @return array{float,float} */
    public function corner(int $corner): array
    {
        return [
            $corner === self::TOP_LEFT || $corner === self::BOTTOM_LEFT ? $this->left : $this->right,
            $corner === self::TOP_LEFT || $corner === self::TOP_RIGHT ? $this->top : $this->bottom,
        ];
    }

    public function shapeKey(): string
    {
        return $this->width() . ':' . $this->height() . ':' . implode(':', array_merge(...$this->radii));
    }
}
