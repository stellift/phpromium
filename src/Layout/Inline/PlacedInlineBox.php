<?php

declare(strict_types=1);

namespace Phpromium\Layout\Inline;

use Phpromium\Dom\Node;
use Phpromium\Layout\Display\DisplayItem;

final class PlacedInlineBox extends InlinePiece
{
    /** @param list<DisplayItem> $items */
    public function __construct(
        Node $node,
        float $width,
        public readonly float $height,
        public readonly float $marginTop,
        public readonly array $items,
    ) {
        parent::__construct(InlineKind::Box, $node, $width);
    }

    public function isCentered(): bool
    {
        return $this->node->tag !== 'img' || ($this->node->style['vertical-align'] ?? '') === 'middle';
    }
}
