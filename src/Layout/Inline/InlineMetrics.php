<?php

declare(strict_types=1);

namespace Phpromium\Layout\Inline;

use Phpromium\Graphics\Font;
use Phpromium\Layout\Box;
use Phpromium\Layout\StyleLength;
use Phpromium\Layout\TextStyle;

final class InlineMetrics
{
    private const NO_BREAK_SPACE = "\u{a0}";

    private function __construct(
        public readonly Font $font,
        public readonly float $size,
        public readonly float $lineHeight,
        public readonly float $ascent,
        public readonly float $descent,
        public readonly float $contentAscent,
        public readonly float $contentDescent,
        public readonly float $letterSpacing,
        public readonly float $wordSpacing,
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
        $wordSpacing = $style['word-spacing'] ?? 'normal';
        $spacing = $style['letter-spacing'] ?? $box->node->parent?->style['letter-spacing'] ?? null;

        return new self(
            font: $font,
            size: $size,
            lineHeight: $lineHeight,
            ascent: $ascent,
            descent: $lineHeight - $ascent,
            contentAscent: round($font->ascent * $size),
            contentDescent: round($font->descent * $size),
            letterSpacing: StyleLength::resolve($spacing, $size, $size) ?? 0.0,
            wordSpacing: $wordSpacing === 'normal' ? 0.0 : StyleLength::resolve($wordSpacing, $size, $font->width(' ', $size)) ?? 0.0,
        );
    }

    public function width(string $text): float
    {
        $width = $this->font->width($text, $this->size);

        if ($this->letterSpacing !== 0.0) {
            $width += $this->letterSpacing * count(Font::chars($text));
        }

        return $this->wordSpacing === 0.0 ? $width : $width + $this->wordSpacing * (substr_count($text, ' ') + substr_count($text, self::NO_BREAK_SPACE));
    }
}
