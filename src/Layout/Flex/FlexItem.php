<?php

declare(strict_types=1);

namespace Phpromium\Layout\Flex;

use Phpromium\Dom\Node;
use Phpromium\Layout\BoxMetrics;
use Phpromium\Layout\BoxType;
use Phpromium\Layout\IntrinsicSizer;

final class FlexItem
{
    private function __construct(
        public readonly Node $node,
        public float $size,
        public float $grow,
        public readonly float $shrink,
        public readonly float $minimum,
        public readonly float $maximum,
    ) {}

    public static function measure(Node $node, IntrinsicSizer $intrinsic, float $containerWidth): self
    {
        [$minimum, $preferred] = $intrinsic->measure($node);
        $style = $node->style;
        $includesEdges = BoxMetrics::isBorderBox($node) || BoxType::isReplaced($node);
        $outside = BoxMetrics::horizontalMargins($node, $containerWidth) + ($includesEdges ? 0 : BoxMetrics::horizontalEdges($node, $containerWidth));
        $basis = BoxMetrics::length($node, ($style['flex-basis'] ?? 'auto') === 'auto' ? 'width' : 'flex-basis', $containerWidth);
        $maximum = (BoxMetrics::length($node, 'max-width', $containerWidth) ?? INF) + $outside;

        return new self(
            node: $node,
            size: min($maximum, $basis === null ? $preferred : $basis + $outside),
            grow: (float) ($style['flex-grow'] ?? 0),
            shrink: (float) ($style['flex-shrink'] ?? 1),
            minimum: min($minimum, $containerWidth, $maximum),
            maximum: $maximum,
        );
    }

    public function hasAutoMargin(string $side): bool
    {
        return ($this->node->style["margin-$side"] ?? '') === 'auto';
    }
}
