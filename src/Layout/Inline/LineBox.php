<?php

declare(strict_types=1);

namespace Phpromium\Layout\Inline;

use Phpromium\Css\Color;
use Phpromium\Dom\Node;
use Phpromium\Graphics\Font;
use Phpromium\Layout\Display\DisplayList;
use Phpromium\Layout\Display\RectangleItem;
use Phpromium\Layout\Display\TextDecoration;
use Phpromium\Layout\Display\TextItem;
use Phpromium\Layout\TextStyle;

final class LineBox
{
    private const MIDDLE_ABOVE_BASELINE = 0.3;
    private const SUPERSCRIPT_RISE = 0.4;
    private const SUBSCRIPT_DROP = 0.2;

    public readonly float $strut;
    private readonly float $strutAscent;
    private readonly float $middle;
    private readonly string $alignment;

    /** @param array<string,mixed> $style */
    public function __construct(private readonly DisplayList $display, array $style)
    {
        $font = Font::pick($style);
        $this->strut = TextStyle::lineHeight($style, $font);
        $this->strutAscent = TextStyle::ascent($style, $font, $this->strut);
        $this->middle = $style['font-size'] * self::MIDDLE_ABOVE_BASELINE;
        $this->alignment = $style['text-align'];
    }

    /** @param list<InlinePiece> $pieces */
    public function place(array $pieces, float $x, float $y, float $availableWidth, float $contentWidth): float
    {
        [$ascent, $descent] = $this->measure($pieces);
        $x += $this->alignmentOffset($availableWidth - $contentWidth);
        $height = $ascent + $descent;
        $baseline = $y + $ascent;
        foreach ($pieces as $piece) {
            if ($piece instanceof PlacedInlineBox) {
                $this->placeBox($piece, $x, $baseline);
            } elseif ($piece->kind !== InlineKind::Indent && $piece->node->style['visibility'] === 'visible') {
                $this->placeText($piece, $x, $y, $height, $baseline);
            }
            $x += $piece->width;
        }

        return $height;
    }

    /**
     * @param list<InlinePiece> $pieces
     * @return array{float,float}
     */
    private function measure(array $pieces): array
    {
        $ascent = $this->strutAscent;
        $descent = $this->strut - $ascent;
        foreach ($pieces as $piece) {
            if ($piece->kind === InlineKind::Word) {
                $style = $piece->node->style;
                $font = Font::pick($style);
                $lineHeight = TextStyle::lineHeight($style, $font);
                $textAscent = TextStyle::ascent($style, $font, $lineHeight);
                $ascent = max($ascent, $textAscent);
                $descent = max($descent, $lineHeight - $textAscent);
            } elseif ($piece instanceof PlacedInlineBox) {
                $isCentered = $piece->isCentered();
                $ascent = max($ascent, $isCentered ? $piece->height / 2 + $this->middle : $piece->height);
                $descent = $isCentered ? max($descent, $piece->height / 2 - $this->middle) : $descent;
            }
        }

        return [$ascent, $descent];
    }

    private function alignmentOffset(float $free): float
    {
        return match (true) {
            str_contains($this->alignment, 'center') => max(0, $free / 2),
            $this->alignment === 'right', $this->alignment === 'end' => max(0, $free),
            default => 0,
        };
    }

    private function placeBox(PlacedInlineBox $box, float $x, float $baseline): void
    {
        $start = $this->display->count();
        $this->display->append($box->items);
        $top = $box->isCentered() ? $baseline - $this->middle - $box->height / 2 : $baseline - $box->height;
        $this->display->shift($start, $x, $top + $box->marginTop);
    }

    private function placeText(InlinePiece $piece, float $x, float $y, float $height, float $baseline): void
    {
        $node = $piece->node;
        $style = $node->style;
        $size = $style['font-size'];
        $font = Font::pick($style);
        $this->addHighlight($piece, $font, $x, $baseline);
        $decoration = TextDecoration::fromStyle($style['text-decoration']);
        if ($piece->text === '' && $decoration === TextDecoration::None) {
            return;
        }
        $color = TextStyle::color($style);
        $this->display->add(new TextItem($x, $y, $piece->width, $height, $node, $piece->text, $font, $size, $color, self::textBaseline($node, $baseline), $decoration));
    }

    private function addHighlight(InlinePiece $piece, Font $font, float $x, float $baseline): void
    {
        $parentStyle = $piece->node->parent->style;
        if ($parentStyle['display'] !== 'inline' || !isset($parentStyle['background-color'])) {
            return;
        }
        $color = Color::parse($parentStyle['background-color']);
        if ($color !== null) {
            $size = $piece->node->style['font-size'];
            $this->display->add(new RectangleItem($x - 1, $baseline - $font->ascent * $size, $piece->width + 2, ($font->ascent + $font->descent) * $size, $color, $piece->node));
        }
    }

    private static function textBaseline(Node $node, float $baseline): float
    {
        $size = $node->style['font-size'];

        return match (true) {
            $node->parent->tag === 'sup', $node->parent->parent?->tag === 'sup' => $baseline - $size * self::SUPERSCRIPT_RISE,
            $node->parent->tag === 'sub' => $baseline + $size * self::SUBSCRIPT_DROP,
            default => $baseline,
        };
    }
}
