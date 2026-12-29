<?php

declare(strict_types=1);

namespace Phpromium\Layout;

use Phpromium\Layout\Grid\Subgrid;

final class ContentSpace
{
    public function __construct(
        public readonly float $width,
        public readonly ?float $height,
        public readonly float $minHeight,
        public readonly float $maxHeight,
        public readonly ?float $percentageHeight,
        public readonly ?Subgrid $subgrid = null,
    ) {}
}
