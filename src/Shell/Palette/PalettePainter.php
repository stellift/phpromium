<?php

declare(strict_types=1);

namespace Phpromium\Shell\Palette;

use Phpromium\Graphics\Canvas;
use Phpromium\Graphics\PixelBounds;
use Phpromium\Shell\Icons\IconPainter;
use Phpromium\Shell\Icons\Mark;
use Phpromium\Shell\Sidebar\TabRow;
use Phpromium\Shell\Text;
use Phpromium\Shell\Theme;
use Phpromium\Shell\Typeface;

final class PalettePainter
{
    private const INPUT_SIZE = 19;
    private const PROMPT_SIZE = 28;
    private const PROMPT_LEFT = 17;
    private const INPUT_LEFT = 54;
    private const INPUT_RIGHT = 20;
    private const ICON_LEFT = 14;
    private const TITLE_LEFT = 44;
    private const PLACEHOLDER = 'Search or enter address';

    private float $offset = 0;

    /** @return list<string> */
    public function paint(Palette $palette, PaletteLayout $layout, Theme $theme, float $highlight): array
    {
        $width = $layout->panel->right - $layout->panel->left;
        $canvas = new Canvas($width, $layout->panel->bottom - $layout->panel->top);
        $canvas->fillRect(0, 0, $width, $canvas->height, $theme->line);
        TabRow::round($canvas, new PixelBounds(1, 1, $width - 1, $canvas->height - 1), $theme->paper, PaletteLayout::RADIUS - 1);
        $this->paintInput($canvas, $palette->field, $theme);
        if ($palette->suggestions !== []) {
            for ($x = 14; $x < $width - 14; $x += 4) {
                $canvas->fillRect($x, PaletteLayout::INPUT_HEIGHT - 1, 2, 2, $theme->line);
            }
        }
        if ($palette->selected >= 0) {
            TabRow::round($canvas, $layout->row($highlight), $theme->hover);
        }
        foreach ($palette->suggestions as $index => $suggestion) {
            self::paintSuggestion($canvas, $suggestion, $layout->row($index), $theme, $index === $palette->selected);
        }

        return $canvas->rows;
    }

    private function paintInput(Canvas $canvas, TextField $field, Theme $theme): void
    {
        $line = new PixelBounds(0, 0, $canvas->width, PaletteLayout::INPUT_HEIGHT);
        Mark::draw($canvas, self::PROMPT_LEFT, intdiv(PaletteLayout::INPUT_HEIGHT - self::PROMPT_SIZE, 2), self::PROMPT_SIZE, $theme);
        $font = Typeface::text();
        $caret = $font->width($field->part(0, $field->caret), self::INPUT_SIZE);
        $visible = $canvas->width - self::INPUT_LEFT - self::INPUT_RIGHT;
        $total = $font->width($field->text, self::INPUT_SIZE);
        $this->offset = max(0, min($this->offset, $total - $visible + 2, $caret), $caret - $visible + 2);
        $left = self::INPUT_LEFT - (int) $this->offset;
        $canvas->clip = new PixelBounds(self::INPUT_LEFT, 0, $canvas->width - self::INPUT_RIGHT, PaletteLayout::INPUT_HEIGHT);
        if ($field->hasSelection()) {
            [$start, $end] = $field->selection();
            $from = $font->width($field->part(0, $start), self::INPUT_SIZE);
            $canvas->fillRect($left + $from, 17, $font->width($field->part($start, $end), self::INPUT_SIZE), 25, Theme::faded(Theme::IRIS, 0.35));
        }
        if ($field->text === '') {
            Text::draw($canvas, $left + 4, $line, self::PLACEHOLDER, $theme->muted, $visible, self::INPUT_SIZE);
        } else {
            $canvas->drawText($left, Text::baseline($line, self::INPUT_SIZE), $field->text, $font, self::INPUT_SIZE, $theme->ink);
        }
        $canvas->fillRect($left + round($caret), 17, 2, 25, $theme->accent);
        $canvas->resetState();
    }

    public function caretAt(TextField $field, float $x): int
    {
        $font = Typeface::text();
        $target = $x - self::INPUT_LEFT + $this->offset;
        $before = 0.0;
        for ($position = 0; ; $position++) {
            $character = $field->part($position, $position + 1);
            $after = $font->width($field->part(0, $position + 1), self::INPUT_SIZE);
            if ($character === '' || $target < ($before + $after) / 2) {
                return $position;
            }
            $before = $after;
        }
    }

    private static function paintSuggestion(Canvas $canvas, Suggestion $suggestion, PixelBounds $row, Theme $theme, bool $isSelected): void
    {
        IconPainter::draw($canvas, $suggestion->icon, $row->left + self::ICON_LEFT, $row->top + 14, $isSelected ? $theme->accent : $theme->muted);
        $actionWidth = Typeface::accent()->width($suggestion->action, Text::SMALL);
        $right = (int) ($row->right - $actionWidth - 14);
        $left = $row->left + self::TITLE_LEFT;
        $end = Text::draw($canvas, $left, $row, $suggestion->title, $theme->ink, ($right - $left) * ($suggestion->detail === '' ? 0.95 : 0.6), 14);
        Text::draw($canvas, (int) $end + 12, $row, $suggestion->detail, $theme->muted, max(0, $right - $end - 28), 12);
        Text::draw($canvas, $right, $row, $suggestion->action, $isSelected ? $theme->accent : $theme->muted, $actionWidth + 1, Text::SMALL, Typeface::accent());
    }
}
