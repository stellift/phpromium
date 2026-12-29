<?php

declare(strict_types=1);

namespace Phpromium\Layout\Painting;

use Phpromium\Layout\Fragment\BoxFragment;

final class PaintScope
{
    public function __construct(
        public readonly ?EffectChain $flow = null,
        public readonly ?EffectChain $absolute = null,
        public readonly ?EffectChain $fixed = null,
        public readonly ?BoxFragment $scroller = null,
        public readonly bool $isInsideFixed = false,
        public readonly bool $hasFixedContainer = false,
    ) {}
}
