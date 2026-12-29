<?php

declare(strict_types=1);

namespace Phpromium\Graphics;

final class AffineTransform
{
    private const EPSILON = 1e-9;

    public function __construct(
        public readonly float $a = 1.0,
        public readonly float $b = 0.0,
        public readonly float $c = 0.0,
        public readonly float $d = 1.0,
        public readonly float $e = 0.0,
        public readonly float $f = 0.0,
    ) {}

    public static function translation(float $x, float $y): self
    {
        return new self(e: $x, f: $y);
    }

    public function after(self $first): self
    {
        return new self(
            $this->a * $first->a + $this->c * $first->b,
            $this->b * $first->a + $this->d * $first->b,
            $this->a * $first->c + $this->c * $first->d,
            $this->b * $first->c + $this->d * $first->d,
            $this->a * $first->e + $this->c * $first->f + $this->e,
            $this->b * $first->e + $this->d * $first->f + $this->f,
        );
    }

    /** @return array{float,float} */
    public function apply(float $x, float $y): array
    {
        return [$this->a * $x + $this->c * $y + $this->e, $this->b * $x + $this->d * $y + $this->f];
    }

    public function inverse(): ?self
    {
        $determinant = $this->a * $this->d - $this->b * $this->c;
        if (abs($determinant) < self::EPSILON) {
            return null;
        }

        return new self(
            $this->d / $determinant,
            -$this->b / $determinant,
            -$this->c / $determinant,
            $this->a / $determinant,
            ($this->c * $this->f - $this->d * $this->e) / $determinant,
            ($this->b * $this->e - $this->a * $this->f) / $determinant,
        );
    }

    public function isTranslation(): bool
    {
        return $this->a === 1.0 && $this->d === 1.0 && $this->b === 0.0 && $this->c === 0.0;
    }

    public function isUniformScale(): bool
    {
        return $this->a > 0 && abs($this->a - $this->d) < self::EPSILON && abs($this->b) < self::EPSILON && abs($this->c) < self::EPSILON;
    }

    /** @return array{float,float,float,float} */
    public function boundsOf(float $left, float $top, float $right, float $bottom): array
    {
        $corners = [$this->apply($left, $top), $this->apply($right, $top), $this->apply($right, $bottom), $this->apply($left, $bottom)];
        $xs = array_column($corners, 0);
        $ys = array_column($corners, 1);

        return [min($xs), min($ys), max($xs), max($ys)];
    }
}
