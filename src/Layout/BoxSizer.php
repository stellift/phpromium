<?php

declare(strict_types=1);

namespace Phpromium\Layout;

use Phpromium\Dom\Node;

final class BoxSizer
{
    public function __construct(private readonly IntrinsicSizer $intrinsic, private readonly ReplacedSizer $replaced) {}

    public function resolve(Node $node, float $x, float $y, float $containerWidth, ?float $forcedWidth, bool $shrinks): BoxGeometry
    {
        $marginLeft = self::margin($node, 'margin-left', $containerWidth);
        $marginRight = self::margin($node, 'margin-right', $containerWidth);
        $margins = ($marginLeft ?? 0) + ($marginRight ?? 0);
        $edges = BoxMetrics::horizontalEdges($node, $containerWidth);
        $width = match (true) {
            $forcedWidth !== null => max($edges, $forcedWidth - $margins),
            BoxType::isReplaced($node) => $this->replaced->size($node, $containerWidth)[0],
            default => $this->flexibleWidth($node, $containerWidth, $margins, $edges, $shrinks),
        };
        if ($marginLeft === null) {
            $free = $shrinks ? 0 : max(0, ($forcedWidth ?? $containerWidth) - $width - $margins);
            $marginLeft = $marginRight === null ? $free / 2 : $free;
        }
        $x += $marginLeft;
        $borderTop = BoxMetrics::borderWidth($node, 'top');
        $borderLeft = BoxMetrics::borderWidth($node, 'left');

        return new BoxGeometry(
            x: $x,
            y: $y,
            width: $width,
            outerWidth: $width + $marginLeft + ($marginRight ?? 0),
            contentX: $x + $borderLeft + BoxMetrics::lengthOrZero($node, 'padding-left', $containerWidth),
            contentY: $y + $borderTop + BoxMetrics::lengthOrZero($node, 'padding-top', $containerWidth),
            contentWidth: max(0, $width - $edges),
            verticalEdges: BoxMetrics::verticalEdges($node, $containerWidth),
            borderTop: $borderTop,
            borderRight: BoxMetrics::borderWidth($node, 'right'),
            borderBottom: BoxMetrics::borderWidth($node, 'bottom'),
            borderLeft: $borderLeft,
        );
    }

    private static function margin(Node $node, string $property, float $containerWidth): ?float
    {
        return isset($node->style[$property]) ? BoxMetrics::length($node, $property, $containerWidth) : 0.0;
    }

    private function flexibleWidth(Node $node, float $containerWidth, float $margins, float $edges, bool $shrinks): float
    {
        $width = BoxMetrics::borderBoxLength($node, 'width', $containerWidth, $edges);
        if ($width === null) {
            $width = max($edges, $containerWidth - $margins);
            if ($shrinks || $node->style['display'] === 'table') {
                [$minimum, $maximum] = $this->intrinsic->measure($node);
                $width = min($maximum - $margins, max($width, $minimum - $margins));
            }
        }
        $width = min($width, BoxMetrics::borderBoxLength($node, 'max-width', $containerWidth, $edges) ?? INF);

        return max($width, BoxMetrics::borderBoxLength($node, 'min-width', $containerWidth, $edges) ?? -INF);
    }
}
