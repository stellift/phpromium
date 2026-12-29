<?php

declare(strict_types=1);

namespace Phpromium\Layout;

use Phpromium\Dom\Node;
use Phpromium\Graphics\Font;
use Phpromium\Layout\Display\TextItem;

final class ListMarker
{
    private const GAP = 0.4;

    public static function create(Node $item, float $x, float $y): TextItem
    {
        $style = $item->style;
        $font = Font::pick($style);
        $size = $style['font-size'];
        $text = self::text($item);
        $width = $font->width($text, $size);
        $lineHeight = TextStyle::lineHeight($style, $font);
        $baseline = $y + TextStyle::ascent($style, $font, $lineHeight);
        $color = TextStyle::color($style);

        return new TextItem($x - $width - $size * self::GAP, $y, $width, $lineHeight, $item, $text, $font, $size, $color, $baseline);
    }

    private static function text(Node $item): string
    {
        return match ($item->style['list-style-type']) {
            'disc' => '•',
            'circle' => '○',
            'square' => '▪',
            default => ($item->attribute('value') ?? self::ordinal($item)) . '.',
        };
    }

    private static function ordinal(Node $item): int
    {
        $ordinal = (int) ($item->parent->attribute('start') ?? 1);
        foreach ($item->parent->children as $sibling) {
            if ($sibling === $item) {
                break;
            }
            if ($sibling->tag === 'li') {
                $ordinal++;
            }
        }

        return $ordinal;
    }
}
