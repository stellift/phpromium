<?php

declare(strict_types=1);

namespace Phpromium\Layout\Table;

use Phpromium\Layout\Box;

final class TableCell
{
    public function __construct(
        public readonly Box $box,
        public readonly int $column,
        public readonly int $columnSpan,
        public readonly int $rowSpan,
    ) {}
}
