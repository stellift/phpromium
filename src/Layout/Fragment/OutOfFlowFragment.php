<?php

declare(strict_types=1);

namespace Phpromium\Layout\Fragment;

use Phpromium\Layout\Box;

final class OutOfFlowFragment extends Fragment
{
    public function __construct(
        Box $box,
        float $freeWidth = 0.0,
        float $freeHeight = 0.0,
        public readonly float $horizontalAlignment = 0.0,
        public readonly float $verticalAlignment = 0.0,
    ) {
        parent::__construct($box, $freeWidth, $freeHeight);
    }
}
