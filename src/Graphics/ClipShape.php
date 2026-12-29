<?php

declare(strict_types=1);

namespace Phpromium\Graphics;

final class ClipShape
{
    /** @param list<list<array{float,float}>> $contours */
    public function __construct(public readonly array $contours, public readonly bool $isEvenOdd = false) {}

    /** @return array{float,float,float,float} */
    public function bounds(): array
    {
        $points = array_merge(...$this->contours);
        if ($points === []) {
            return [0.0, 0.0, 0.0, 0.0];
        }
        $xs = array_column($points, 0);
        $ys = array_column($points, 1);

        return [min($xs), min($ys), max($xs), max($ys)];
    }

    public function isRectangular(): bool
    {
        if (count($this->contours) !== 1 || count($this->contours[0]) !== 4) {
            return false;
        }
        [$first, $second, $third, $fourth] = $this->contours[0];

        return $first[1] === $second[1] && $second[0] === $third[0] && $third[1] === $fourth[1] && $fourth[0] === $first[0];
    }

    public function contains(float $x, float $y): bool
    {
        $winding = 0;
        foreach ($this->contours as $points) {
            [$previousX, $previousY] = $points[count($points) - 1];
            foreach ($points as [$nextX, $nextY]) {
                $isPreviousBelow = $previousY <= $y;
                if ($isPreviousBelow !== ($nextY <= $y) && $x < $previousX + ($y - $previousY) * ($nextX - $previousX) / ($nextY - $previousY)) {
                    $winding += $isPreviousBelow ? 1 : -1;
                }
                [$previousX, $previousY] = [$nextX, $nextY];
            }
        }

        return $this->isEvenOdd ? $winding % 2 !== 0 : $winding !== 0;
    }
}
