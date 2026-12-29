<?php

declare(strict_types=1);

namespace Phpromium\Layout\Grid;

use Phpromium\Layout\Box;
use Phpromium\Layout\Fragment\BoxFragment;

final class GridItem
{
    public ?BoxFragment $fragment = null;

    public function __construct(
        public readonly Box $box,
        public ?int $row,
        public int $rowSpan,
        public ?int $column,
        public int $columnSpan,
    ) {}
}
