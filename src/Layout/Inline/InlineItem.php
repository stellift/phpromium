<?php

declare(strict_types=1);

namespace Phpromium\Layout\Inline;

use Phpromium\Layout\Box;
use Phpromium\Layout\Fragment\BoxFragment;

final class InlineItem
{
    public function __construct(
        public readonly InlineKind $kind,
        public readonly Box $box,
        public readonly float $width = 0.0,
        public readonly string $text = '',
        public readonly bool $wraps = true,
        public readonly bool $breaksBefore = false,
        public readonly ?BoxFragment $fragment = null,
        public readonly ?WordRun $run = null,
    ) {}
}
