<?php

declare(strict_types=1);

namespace Phpromium\Layout;

use Phpromium\Css\Length;
use Phpromium\Dom\Node;

final class BoxMetrics
{
    private const KEYWORD_BORDER_WIDTH = 1.0;

    public static function length(Node $node, string $property, ?float $percentageBase): ?float
    {
        return Length::resolve($node->style[$property] ?? null, $node->style['font-size'], $percentageBase);
    }

    public static function lengthOrZero(Node $node, string $property, float $percentageBase = 0): float
    {
        return self::length($node, $property, $percentageBase) ?? 0;
    }

    public static function borderWidth(Node $node, string $side): float
    {
        if (in_array($node->style["border-$side-style"] ?? 'none', ['none', 'hidden'], true)) {
            return 0;
        }

        $width = Length::resolve($node->style["border-$side-width"] ?? '3px', $node->style['font-size'], 0) ?? self::KEYWORD_BORDER_WIDTH;

        return $width > 0 ? max(1.0, floor($width)) : 0.0;
    }

    public static function horizontalMargins(Node $node, float $percentageBase = 0): float
    {
        return self::lengthOrZero($node, 'margin-left', $percentageBase) + self::lengthOrZero($node, 'margin-right', $percentageBase);
    }

    public static function horizontalEdges(Node $node, float $percentageBase = 0): float
    {
        return self::edges($node, 'left', 'right', $percentageBase);
    }

    public static function verticalEdges(Node $node, float $percentageBase = 0): float
    {
        return self::edges($node, 'top', 'bottom', $percentageBase);
    }

    private static function edges(Node $node, string $start, string $end, float $percentageBase): float
    {
        return self::lengthOrZero($node, "padding-$start", $percentageBase)
            + self::lengthOrZero($node, "padding-$end", $percentageBase)
            + self::borderWidth($node, $start)
            + self::borderWidth($node, $end);
    }

    public static function isBorderBox(Node $node): bool
    {
        return ($node->style['box-sizing'] ?? '') === 'border-box';
    }

    public static function borderBoxLength(Node $node, string $property, ?float $percentageBase, float $edges): ?float
    {
        $length = self::length($node, $property, $percentageBase);
        if ($length === null) {
            return null;
        }

        return max($edges, self::isBorderBox($node) ? $length : $length + $edges);
    }
}
