<?php

declare(strict_types=1);

namespace Phpromium\Layout\Controls;

use Phpromium\Dom\FormControl;
use Phpromium\Dom\Node;
use Phpromium\Graphics\Font;
use Phpromium\Layout\BoxMetrics;
use Phpromium\Layout\TextStyle;

final class ControlSize
{
    public const LIST_OPTION_PADDING = 2;
    private const LIST_ROW_EM = 1.2;
    private const LIST_ROW_PADDING = 1;
    private const TICKABLE_SIZE = 13;
    private const SCROLLBAR_WIDTH = 15;
    private const DROPDOWN_PADDING_X = 20;
    private const DROPDOWN_PADDING_Y = 2;
    private const DEFAULT_COLUMNS = 20;
    private const DEFAULT_ROWS = 2;
    private const LABELED_INPUT_TYPES = ['submit', 'button', 'reset'];
    private const RANGE_WIDTH = 129.0;
    private const RANGE_HEIGHT = 16.0;

    public static function naturalWidth(Node $control): float
    {
        if (FormControl::isTickable($control)) {
            return self::TICKABLE_SIZE - BoxMetrics::horizontalEdges($control);
        }
        $fontSize = $control->style['font-size'];
        $font = Font::pick($control->style);

        return match (true) {
            $control->tag === 'textarea' => max(1, (int) ($control->attribute('cols') ?? self::DEFAULT_COLUMNS)) * round($font->averageWidth * $fontSize) + self::SCROLLBAR_WIDTH,
            $control->tag === 'select' => self::selectWidth($control, $font, $fontSize),
            DateField::is($control) => DateField::width($control, $font, $fontSize),
            ControlType::isInput($control, 'range') => self::RANGE_WIDTH,
            ControlType::isInput($control, 'file') => ceil(FileField::width($control, $font, $fontSize)),
            in_array(FormControl::type($control), self::LABELED_INPUT_TYPES, true) => $font->width(ControlText::of($control), $fontSize),
            default => self::textFieldWidth($control, $font, $fontSize),
        };
    }

    private static function textFieldWidth(Node $control, Font $font, float $fontSize): float
    {
        $character = round($font->averageWidth * $fontSize);

        return (max(1, (int) ($control->attribute('size') ?? self::DEFAULT_COLUMNS)) - 1) * $character + max($character, round($font->maximumWidth * $fontSize));
    }

    private static function selectWidth(Node $select, Font $font, float $fontSize): float
    {
        $labels = array_map(static fn(Node $option) => $font->width(ControlText::ofOption($option), $fontSize), FormControl::options($select));
        $width = max([0.0, ...$labels]);
        if (ControlType::isList($select)) {
            return $width + 2 * self::LIST_OPTION_PADDING;
        }

        return ceil($width) + (ControlType::hasNativeLook($select) ? self::DROPDOWN_PADDING_X : 0);
    }

    public static function naturalHeight(Node $control): float
    {
        if (FormControl::isTickable($control)) {
            return self::TICKABLE_SIZE - BoxMetrics::verticalEdges($control);
        }
        $fontSize = $control->style['font-size'];
        $font = Font::pick($control->style);
        $lineHeight = TextStyle::lineHeight($control->style, $font);

        return match (true) {
            $control->tag === 'textarea' => $lineHeight * max(1, (int) ($control->attribute('rows') ?? self::DEFAULT_ROWS)),
            ControlType::isList($control) => self::listRowHeight($control) * ControlType::listRows($control),
            ControlType::isDropdown($control) && ControlType::hasNativeLook($control) => ControlText::contentHeight($font, $fontSize) + self::DROPDOWN_PADDING_Y,
            DateField::is($control) => DateField::height($lineHeight, $fontSize),
            ControlType::isInput($control, 'range') => self::RANGE_HEIGHT,
            ControlType::isInput($control, 'file') => $lineHeight + FileField::BUTTON_EDGES,
            default => $lineHeight,
        };
    }

    public static function listRowHeight(Node $list): float
    {
        return $list->style['font-size'] * self::LIST_ROW_EM + self::LIST_ROW_PADDING;
    }
}
