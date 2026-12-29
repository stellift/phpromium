<?php

declare(strict_types=1);

namespace Phpromium\Shell\Palette;

use Phpromium\Graphics\Canvas;
use Phpromium\Graphics\PixelBounds;
use Phpromium\Shell\Text;
use Phpromium\Shell\Theme;
use Phpromium\Shell\Typeface;

final class FieldPainter
{
    private const CARET_WIDTH = 2;
    private const LINE_SHARE = 1.32;

    private float $offset = 0;

    public function __construct(private readonly float $size) {}

    public function paint(Canvas $canvas, PixelBounds $area, TextField $field, Theme $theme, string $placeholder): void
    {
        $font = Typeface::text();
        $caret = $font->width($field->part(0, $field->caret), $this->size);
        $visible = $area->right - $area->left;
        $total = $font->width($field->text, $this->size);
        $this->offset = max(0, min($this->offset, $total - $visible + self::CARET_WIDTH, $caret), $caret - $visible + self::CARET_WIDTH);
        $left = $area->left - (int) $this->offset;
        $height = (int) round($this->size * self::LINE_SHARE);
        $top = intdiv($area->top + $area->bottom - $height, 2);
        $clip = $canvas->clip;
        $canvas->clip = $clip->intersect($area);
        if ($field->hasSelection()) {
            [$start, $end] = $field->selection();
            $from = $font->width($field->part(0, $start), $this->size);
            $canvas->fillRect($left + $from, $top, $font->width($field->part($start, $end), $this->size), $height, Theme::faded(Theme::IRIS, 0.35));
        }
        if ($field->text === '') {
            Text::draw($canvas, $left + 2 * self::CARET_WIDTH, $area, $placeholder, $theme->muted, $visible, $this->size);
        } else {
            $canvas->drawText($left, Text::baseline($area, $this->size), $field->text, $font, $this->size, $theme->ink);
        }
        $canvas->fillRect($left + round($caret), $top, self::CARET_WIDTH, $height, $theme->accent);
        $canvas->clip = $clip;
    }

    /** @param float $x the distance from the left of the painted area */
    public function caretAt(TextField $field, float $x): int
    {
        $font = Typeface::text();
        $target = $x + $this->offset;
        $before = 0.0;
        for ($position = 0; ; $position++) {
            $character = $field->part($position, $position + 1);
            $after = $font->width($field->part(0, $position + 1), $this->size);
            if ($character === '' || $target < ($before + $after) / 2) {
                return $position;
            }
            $before = $after;
        }
    }
}
