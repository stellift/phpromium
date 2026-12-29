<?php

declare(strict_types=1);

namespace Phpromium\Paint;

use Phpromium\Graphics\AffineTransform;
use Phpromium\Graphics\GrayMask;
use Phpromium\Graphics\PixelBounds;
use Phpromium\Graphics\RoundedClip;
use Phpromium\Layout\Display\PushEffectItem;

final class EffectState
{
    /**
     * @param list<GrayMask> $masks
     * @param ?list<string> $backdrop
     */
    public function __construct(
        public readonly PixelBounds $clip,
        public readonly AffineTransform $transform,
        public readonly bool $isPinned,
        public readonly bool $isTransformed,
        public readonly ?RoundedClip $corners,
        public readonly array $masks,
        public readonly ?array $backdrop,
        public readonly PushEffectItem $effect,
    ) {}
}
