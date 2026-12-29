<?php

declare(strict_types=1);

namespace Phpromium\Layout;

use Phpromium\Dom\Node;

final class FloatContext
{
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
            if ($y >= $box->bottom || $y + $height <= $box->top) {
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
            if ($box->bottom > $y) {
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

    public function clear(Node $node, float $y): float
    {
        $side = $node->style['clear'] ?? 'none';
        if ($side === 'none') {
            return $y;
        }
        foreach ($this->boxes as $box) {
            if ($side === 'both' || $side === $box->side) {
                $y = max($y, $box->bottom);
            }
        }

        return $y;
    }
}
