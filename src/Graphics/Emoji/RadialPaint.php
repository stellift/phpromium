<?php

declare(strict_types=1);

namespace Phpromium\Graphics\Emoji;

final class RadialPaint implements PaintSource
{
    private const TRANSPARENT = [0.0, 0.0, 0.0, 0.0];
    private const EPSILON = 1e-6;

    private readonly float $growth;
    private readonly float $quadratic;

    public function __construct(
        private readonly ColorLine $colors,
        private readonly int $startX,
        private readonly int $startY,
        private readonly int $startRadius,
        private readonly int $endX,
        private readonly int $endY,
        int $endRadius,
    ) {
        $this->growth = $endRadius - $startRadius;
        $this->quadratic = ($endX - $startX) ** 2 + ($endY - $startY) ** 2 - $this->growth ** 2;
    }

    public function colorAt(float $x, float $y): array
    {
        $x -= $this->startX;
        $y -= $this->startY;
        $half = $x * ($this->endX - $this->startX) + $y * ($this->endY - $this->startY) + $this->startRadius * $this->growth;
        $constant = $x * $x + $y * $y - $this->startRadius ** 2;
        foreach ($this->positions($half, $constant) as $position) {
            if ($this->startRadius + $position * $this->growth >= 0) {
                return $this->colors->at($position);
            }
        }

        return self::TRANSPARENT;
    }

    /** @return list<float> circles through the point, the outermost first */
    private function positions(float $half, float $constant): array
    {
        if (abs($this->quadratic) < self::EPSILON) {
            return abs($half) < self::EPSILON ? [] : [$constant / (2 * $half)];
        }
        $discriminant = $half * $half - $this->quadratic * $constant;
        if ($discriminant < 0) {
            return [];
        }
        $root = sqrt($discriminant);
        $positions = [($half + $root) / $this->quadratic, ($half - $root) / $this->quadratic];
        rsort($positions);

        return $positions;
    }
}
