<?php

declare(strict_types=1);

namespace Phpromium\Layout\Flex;

use Phpromium\Layout\Box;
use Phpromium\Layout\Fragment\BoxFragment;

final class FlexItem
{
    public float $target;
    public bool $isFrozen = false;
    public float $crossSize = 0.0;
    public ?BoxFragment $fragment = null;

    public function __construct(
        public readonly Box $box,
        public readonly float $base,
        public readonly float $edges,
        public readonly float $hypothetical,
        public readonly float $minimum,
        public readonly float $maximum,
        public readonly float $grow,
        public readonly float $shrink,
        public readonly float $mainMargins,
        public readonly float $crossMargins,
        public readonly string $alignment,
    ) {
        $this->target = $hypothetical;
    }
}
