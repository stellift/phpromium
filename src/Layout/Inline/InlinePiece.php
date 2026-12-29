<?php

declare(strict_types=1);

namespace Phpromium\Layout\Inline;

use Phpromium\Dom\Node;

class InlinePiece
{
    public function __construct(
        public readonly InlineKind $kind,
        public readonly Node $node,
        public readonly float $width = 0.0,
        public readonly string $text = '',
    ) {}
}
