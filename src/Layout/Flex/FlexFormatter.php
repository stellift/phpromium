<?php

declare(strict_types=1);

namespace Phpromium\Layout\Flex;

use Phpromium\Dom\Node;
use Phpromium\Layout\BoxMetrics;
use Phpromium\Layout\BoxType;
use Phpromium\Layout\ItemFormatter;
use Phpromium\Layout\PlacedItem;

final class FlexFormatter extends ItemFormatter
{
    public function format(): float
    {
        $top = $this->y;
        $nodes = $this->collectItems();
        $direction = $this->container->style['flex-direction'] ?? 'row';
        if (str_ends_with($direction, 'reverse')) {
            $nodes = array_reverse($nodes);
        }
        str_starts_with($direction, 'column') ? $this->placeColumn($nodes) : $this->placeLines($this->breakLines($nodes));

        return $this->y - $top;
    }

    /** @param list<Node> $nodes */
    private function placeColumn(array $nodes): void
    {
        $gap = BoxMetrics::lengthOrZero($this->container, 'row-gap', $this->width);
        foreach ($nodes as $index => $node) {
            $this->y += ($index > 0 ? $gap : 0) + BoxMetrics::lengthOrZero($node, 'margin-top', $this->width);
            $alignment = $this->alignment($node);
            $shrinks = !in_array($alignment, ['stretch', 'normal', 'auto'], true);
            $start = $this->context->display->count();
            $placed = $this->boxes->place($node, $this->x, $this->y, $this->width, null, $shrinks);
            $this->context->display->shift($start, self::alignmentOffset($alignment, max(0, $this->width - $placed->outerWidth)), 0);
            $this->y += $placed->height + BoxMetrics::lengthOrZero($node, 'margin-bottom', $this->width);
        }
    }

    private function alignment(Node $node): string
    {
        return $node->style['align-self'] ?? $this->container->style['align-items'] ?? 'stretch';
    }

    private static function alignmentOffset(string $alignment, float $free): float
    {
        return match (true) {
            $alignment === 'center' => $free / 2,
            str_ends_with($alignment, 'end') => $free,
            default => 0,
        };
    }

    /**
     * @param list<Node> $nodes
     * @return list<FlexLine>
     */
    private function breakLines(array $nodes): array
    {
        $gap = $this->columnGap();
        $wraps = str_starts_with($this->container->style['flex-wrap'] ?? '', 'wrap');
        $lines = [];
        $line = null;
        foreach ($nodes as $node) {
            $item = FlexItem::measure($node, $this->context->intrinsic, $this->width);
            if ($line === null || ($wraps && !$line->hasRoomFor($item))) {
                $lines[] = $line = new FlexLine($this->width, $gap);
            }
            $line->add($item);
        }

        return $lines;
    }

    private function columnGap(): float
    {
        return BoxMetrics::lengthOrZero($this->container, 'column-gap', $this->width);
    }

    /** @param list<FlexLine> $lines */
    private function placeLines(array $lines): void
    {
        $gap = BoxMetrics::lengthOrZero($this->container, 'row-gap', $this->width);
        $minimumHeight = count($lines) === 1 ? $this->specifiedHeight() : 0.0;
        foreach ($lines as $index => $line) {
            $this->y += $index > 0 ? $gap : 0;
            $line->resolveSizes();
            $placedItems = $this->placeLine($line);
            $height = max([$minimumHeight, 0.0, ...array_column($placedItems, 'height')]);
            foreach ($placedItems as $placed) {
                $this->alignItem($placed, $height);
            }
            $this->y += $height;
        }
    }

    private function specifiedHeight(): float
    {
        $height = BoxMetrics::length($this->container, 'height', null) ?? BoxMetrics::length($this->container, 'min-height', null) ?? 0;

        return $height - (BoxMetrics::isBorderBox($this->container) ? BoxMetrics::verticalEdges($this->container, $this->width) : 0);
    }

    /** @return list<PlacedItem> */
    private function placeLine(FlexLine $line): array
    {
        $autoMargins = $line->autoMarginCount();
        $autoMargin = $autoMargins > 0 ? $line->free / $autoMargins : 0.0;
        [$offset, $spacing] = $autoMargins > 0 ? [0, 0] : $line->justify($this->container->style['justify-content'] ?? '');
        $gap = $this->columnGap();
        $x = $offset + $this->x;
        $placedItems = [];
        foreach ($line->items as $item) {
            $x += $item->hasAutoMargin('left') ? $autoMargin : 0;
            $placedItems[] = $this->placeFlexItem($item, $x);
            $x += $item->size + $gap + $spacing;
            $x += $item->hasAutoMargin('right') ? $autoMargin : 0;
        }

        return $placedItems;
    }

    private function placeFlexItem(FlexItem $item, float $x): PlacedItem
    {
        $marginTop = BoxMetrics::lengthOrZero($item->node, 'margin-top', $this->width);
        $placed = $this->placeItem($item->node, $x, $this->y + $marginTop, $this->width, $item->size);
        $placed->height = $placed->height + $marginTop + BoxMetrics::lengthOrZero($item->node, 'margin-bottom', $this->width);

        return $placed;
    }

    private function alignItem(PlacedItem $placed, float $lineHeight): void
    {
        $alignment = $this->alignment($placed->node);
        $free = $lineHeight - $placed->height;
        if ($alignment !== 'stretch' && $alignment !== 'normal') {
            $this->context->display->shift($placed->start, 0, self::alignmentOffset($alignment, $free), $placed->end);
        } elseif (!isset($placed->node->style['height']) && !BoxType::isReplaced($placed->node)) {
            $placed->background->height += $free;
        }
    }
}
