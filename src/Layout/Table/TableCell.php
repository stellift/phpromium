<?php

declare(strict_types=1);

namespace Phpromium\Layout\Table;

use Phpromium\Dom\Node;

final class TableCell
{
    public function __construct(
        public readonly Node $node,
        public readonly int $column,
        public readonly int $columnSpan,
        public readonly int $rowSpan,
    ) {}
}
