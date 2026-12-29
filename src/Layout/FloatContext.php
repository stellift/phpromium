<?php

declare(strict_types=1);

namespace Phpromium\Layout;

final class FloatContext
{
    private const TOLERANCE = 0.001;

    /** @var list<FloatingBox> */
    private array $boxes = [];

    public function add(FloatingBox $box): void
    {
        $this->boxes[] = $box;
    }

    public function isEmpty(): bool
    {
        return $this->boxes === [];
    }

    /** @return array{float,float} */
    public function freeRange(float $y, float $height, float $x, float $width): array
    {
        $left = $x;
        $right = $x + $width;
        foreach ($this->boxes as $box) {
            if ($y >= $box->bottom - self::TOLERANCE || $y + $height <= $box->top) {
                continue;
            }
            if ($box->side === 'left') {
                $left = max($left, $box->right);
            } else {
                $right = min($right, $box->left);
            }
        }

        return [$left, max($left, $right)];
    }

    public function nextBottom(float $y): ?float
    {
        $next = INF;
        foreach ($this->boxes as $box) {
            if ($box->bottom - self::TOLERANCE > $y) {
                $next = min($next, $box->bottom);
            }
        }

        return $next === INF ? null : $next;
    }

    public function lowestBottom(): float
    {
        $lowest = -INF;
        foreach ($this->boxes as $box) {
            $lowest = max($lowest, $box->bottom);
        }

        return $lowest;
    }

    public function lastTop(): float
    {
        return $this->boxes === [] ? -INF : end($this->boxes)->top;
    }

    public function clear(Box $box, float $y): float
    {
        $side = $box->style['clear'] ?? 'none';
        if ($side === 'none') {
            return $y;
        }
        foreach ($this->boxes as $floating) {
            if ($side === 'both' || $side === $floating->side) {
                $y = max($y, $floating->bottom);
            }
        }

        return $y;
    }
}
