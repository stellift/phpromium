<?php

declare(strict_types=1);

namespace Phpromium\Layout\Inline;

use Phpromium\Graphics\Font;
use Phpromium\Layout\Box;
use Phpromium\Layout\StyleLength;
use Phpromium\Layout\TextStyle;

final class InlineMetrics
{
    private function __construct(
        public readonly Font $font,
        public readonly float $size,
        public readonly float $lineHeight,
        public readonly float $ascent,
        public readonly float $descent,
        public readonly float $contentAscent,
        public readonly float $contentDescent,
        public readonly float $letterSpacing,
    ) {}

    public static function of(Box $box): self
    {
        return $box->inlineMetrics ??= self::measure($box);
    }

    private static function measure(Box $box): self
    {
        $style = $box->style;
        $font = Font::pick($style);
        $size = $style['font-size'];
        $lineHeight = TextStyle::lineHeight($style, $font);
        $ascent = TextStyle::ascent($style, $font, $lineHeight);
        $spacing = $style['letter-spacing'] ?? $box->node->parent?->style['letter-spacing'] ?? null;

        return new self(
            font: $font,
            size: $size,
            lineHeight: $lineHeight,
            ascent: $ascent,
            descent: $lineHeight - $ascent,
            contentAscent: $font->ascent * $size,
            contentDescent: $font->descent * $size,
            letterSpacing: StyleLength::resolve($spacing, $size, $size) ?? 0.0,
        );
    }

    public function width(string $text): float
    {
        $width = $this->font->width($text, $this->size);

        return $this->letterSpacing === 0.0 ? $width : $width + $this->letterSpacing * count(Font::chars($text));
    }
}
