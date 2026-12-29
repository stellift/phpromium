<?php

declare(strict_types=1);

namespace Phpromium\Layout\Grid;

use Phpromium\Dom\Node;
use Phpromium\Layout\BoxMetrics;
use Phpromium\Layout\ItemFormatter;
use Phpromium\Layout\PlacedItem;

final class GridFormatter extends ItemFormatter
{
    /** @var list<PlacedItem> */
    private array $row = [];

    public function format(): float
    {
        $top = $this->y;
        $rowGap = BoxMetrics::lengthOrZero($this->container, 'row-gap', $this->width);
        $columnGap = BoxMetrics::lengthOrZero($this->container, 'column-gap', $this->width);
        $style = $this->container->style;
        $tracks = new GridTracks($style['grid-template-columns'] ?? '1fr', $style['font-size'], $this->width, $columnGap);
        $column = 0;
        foreach ($this->collectItems() as $node) {
            $span = self::columnSpan($node, $tracks->count());
            if ($column + $span > $tracks->count()) {
                $this->y += $this->finishRow() + $rowGap;
                $column = 0;
            }
            $x = $this->x + $tracks->offset($column) + $column * $columnGap;
            $this->row[] = $this->placeItem($node, $x, $this->y, $tracks->spanWidth($column, $span));
            $column += $span;
        }

        return $this->y + $this->finishRow() - $top;
    }

    private static function columnSpan(Node $node, int $columnCount): int
    {
        $placement = $node->style['grid-column'] ?? '';
        $span = 1;
        if (preg_match('/span\s+(\d+)/', $placement, $match)) {
            $span = (int) $match[1];
        } elseif (preg_match('~^(\d+)\s*/\s*(-?\d+)$~', $placement, $match)) {
            $span = (int) $match[2] < 0 ? $columnCount : (int) $match[2] - (int) $match[1];
        }

        return max(1, min($span, $columnCount));
    }

    private function finishRow(): float
    {
        $height = max([0.0, ...array_column($this->row, 'height')]);
        foreach ($this->row as $placed) {
            $placed->background->height += $height - $placed->height;
        }
        $this->row = [];

        return $height;
    }
}
