<?php

declare(strict_types=1);

namespace Phpromium\Svg;

final class Matrix
{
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
        return new self(1, 0, 0, 1, $x, $y);
    }

    public static function scaling(float $x, float $y): self
    {
        return new self($x, 0, 0, $y);
    }

    public static function rotation(float $degrees): self
    {
        $cosine = cos(deg2rad($degrees));
        $sine = sin(deg2rad($degrees));

        return new self($cosine, $sine, -$sine, $cosine);
    }

    public function multiply(self $inner): self
    {
        return new self(
            $this->a * $inner->a + $this->c * $inner->b,
            $this->b * $inner->a + $this->d * $inner->b,
            $this->a * $inner->c + $this->c * $inner->d,
            $this->b * $inner->c + $this->d * $inner->d,
            $this->a * $inner->e + $this->c * $inner->f + $this->e,
            $this->b * $inner->e + $this->d * $inner->f + $this->f,
        );
    }

    /** @return array{float,float} */
    public function apply(float $x, float $y): array
    {
        return [$this->a * $x + $this->c * $y + $this->e, $this->b * $x + $this->d * $y + $this->f];
    }

    public function meanScale(): float
    {
        return sqrt(abs($this->determinant()));
    }

    public function inverse(): ?self
    {
        $determinant = $this->determinant();
        if (abs($determinant) < 1e-12) {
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

    private function determinant(): float
    {
        return $this->a * $this->d - $this->b * $this->c;
    }
}
