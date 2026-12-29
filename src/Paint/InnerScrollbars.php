<?php

declare(strict_types=1);

namespace Phpromium\Paint;

use Phpromium\Graphics\AffineTransform;
use Phpromium\Graphics\Canvas;
use Phpromium\Layout\Display\PushEffectItem;
use Phpromium\Paint\Style\ScrollbarColor;

final class InnerScrollbars
{
    private const THICKNESS = 5.0;
    private const MARGIN = 2.0;
    private const MIN_THUMB = 20.0;

    public static function paint(Canvas $canvas, PushEffectItem $effect, float $offset): void
    {
        $style = $effect->node->style;
        if (($style['scrollbar-width'] ?? 'auto') === 'none') {
            return;
        }
        $color = ScrollbarColor::of($style);
        $scrolled = $canvas->transform;
        $canvas->transform = $scrolled->after(AffineTransform::translation($effect->scrollX, $effect->scrollY));
        $top = $effect->y + $offset;
        if (self::isScrollable($style, 'y') && $effect->contentHeight > $effect->height + 1) {
            [$start, $length] = self::thumb($effect->height, $effect->contentHeight, $effect->scrollY);
            $canvas->fillRect($effect->x + $effect->width - self::THICKNESS - self::MARGIN, $top + $start, self::THICKNESS, $length, $color);
        }
        if (self::isScrollable($style, 'x') && $effect->contentWidth > $effect->width + 1) {
            [$start, $length] = self::thumb($effect->width, $effect->contentWidth, $effect->scrollX);
            $canvas->fillRect($effect->x + $start, $top + $effect->height - self::THICKNESS - self::MARGIN, $length, self::THICKNESS, $color);
        }
        $canvas->transform = $scrolled;
    }

    /** @param array<string,mixed> $style */
    private static function isScrollable(array $style, string $axis): bool
    {
        return in_array($style["overflow-$axis"] ?? $style['overflow'] ?? '', ['auto', 'scroll', 'overlay'], true);
    }

    /** @return array{float,float} */
    private static function thumb(float $visible, float $content, float $scroll): array
    {
        $length = min($visible, max(self::MIN_THUMB, $visible * $visible / $content));

        return [$scroll / ($content - $visible) * ($visible - $length), $length];
    }
}
