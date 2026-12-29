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
    private const MIN_WIDTH_FOR_ACTION = 260;
    private const PLACEHOLDER = 'Search or enter address';

    private readonly FieldPainter $field;

    public function __construct()
    {
        $this->field = new FieldPainter(self::INPUT_SIZE);
    }

    /** @return list<string> */
    public function paint(Palette $palette, PaletteLayout $layout, Theme $theme, float $highlight): array
    {
        $width = $layout->panel->right - $layout->panel->left;
        $canvas = new Canvas($width, $layout->panel->bottom - $layout->panel->top);
        $canvas->fillRect(0, 0, $width, $canvas->height, $theme->line);
        TabRow::round($canvas, new PixelBounds(1, 1, $width - 1, $canvas->height - 1), $theme->paper, PaletteLayout::RADIUS - 1);
        $hasInput = $layout->inputHeight > 0;
        $hasInput && $this->paintInput($canvas, $palette->field, $theme);
        if ($hasInput && $palette->suggestions !== []) {
            for ($x = 14; $x < $width - 14; $x += 4) {
                $canvas->fillRect($x, PaletteLayout::INPUT_HEIGHT - 1, 2, 2, $theme->line);
            }
        }
        if ($palette->selected >= 0) {
            TabRow::round($canvas, $layout->row($highlight), $theme->hover);
        }
        foreach ($palette->suggestions as $index => $suggestion) {
            self::paintSuggestion($canvas, $suggestion, $layout, $layout->row($index), $theme, $index === $palette->selected);
        }

        return $canvas->rows;
    }

    private function paintInput(Canvas $canvas, TextField $field, Theme $theme): void
    {
        Mark::draw($canvas, self::PROMPT_LEFT, intdiv(PaletteLayout::INPUT_HEIGHT - self::PROMPT_SIZE, 2), self::PROMPT_SIZE, $theme);
        $area = new PixelBounds(self::INPUT_LEFT, 0, $canvas->width - self::INPUT_RIGHT, PaletteLayout::INPUT_HEIGHT);
        $this->field->paint($canvas, $area, $field, $theme, self::PLACEHOLDER);
    }

    public function caretAt(TextField $field, float $x): int
    {
        return $this->field->caretAt($field, $x - self::INPUT_LEFT);
    }

    private static function paintSuggestion(Canvas $canvas, Suggestion $suggestion, PaletteLayout $layout, PixelBounds $row, Theme $theme, bool $isSelected): void
    {
        IconPainter::draw($canvas, $suggestion->icon, $row->left + $layout->iconLeft, $row->top + 14, $isSelected ? $theme->accent : $theme->muted);
        $action = $canvas->width < self::MIN_WIDTH_FOR_ACTION ? '' : $suggestion->action;
        $actionWidth = Typeface::accent()->width($action, Text::SMALL);
        $right = (int) ($row->right - $actionWidth - 14);
        $left = $row->left + $layout->titleLeft;
        $end = Text::draw($canvas, $left, $row, $suggestion->title, $theme->ink, ($right - $left) * ($suggestion->detail === '' ? 0.95 : 0.6), 14);
        Text::draw($canvas, (int) $end + 12, $row, $suggestion->detail, $theme->muted, max(0, $right - $end - 28), 12);
        Text::draw($canvas, $right, $row, $action, $isSelected ? $theme->accent : $theme->muted, $actionWidth + 1, Text::SMALL, Typeface::accent());
    }
}
