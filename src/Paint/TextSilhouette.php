<?php

declare(strict_types=1);

namespace Phpromium\Paint;

use Phpromium\Dom\Node;
use Phpromium\Graphics\Canvas;
use Phpromium\Layout\Display\DisplayItem;
use Phpromium\Layout\Display\PopEffectItem;
use Phpromium\Layout\Display\PushEffectItem;
use Phpromium\Layout\Display\TextItem;

final class TextSilhouette
{
    /** @param list<DisplayItem> $items */
    public static function paint(Canvas $canvas, array $items, int $boxIndex, float $offset): void
    {
        $box = $items[$boxIndex];
        $texts = new TextPainter($canvas);
        $depth = 0;
        for ($index = $boxIndex + 1, $end = count($items); $index < $end && $depth >= 0; $index++) {
            $item = $items[$index];
            if ($item instanceof PushEffectItem) {
                $depth++;
            } elseif ($item instanceof PopEffectItem) {
                $depth--;
            } elseif ($item instanceof TextItem && self::isInside($item, $box, $box->node)) {
                $texts->paintSilhouette($item, $offset);
            }
        }
    }

    private static function isInside(TextItem $text, DisplayItem $box, Node $element): bool
    {
        return $text->y < $box->y + $box->height
            && $text->y + $text->height > $box->y
            && $text->x < $box->x + $box->width
            && $text->x + $text->width > $box->x
            && $element->contains($text->node);
    }
}
