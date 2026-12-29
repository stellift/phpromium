<?php

declare(strict_types=1);

namespace Phpromium\Layout\Controls;

use Phpromium\Dom\FormControl;
use Phpromium\Dom\Node;
use Phpromium\Graphics\Font;
use Phpromium\Layout\BoxMetrics;
use Phpromium\Layout\TextStyle;

final class ControlText
{
    private const DEFAULT_LABELS = ['submit' => 'Enviar', 'reset' => 'Limpar'];
    private const GROUP_INDENT = '    ';
    private const SWATCH_PADDING = 4;

    public static function baseline(Node $control, float $height): float
    {
        if (ControlType::isInput($control, 'range')) {
            return $height;
        }
        if (ControlType::isInput($control, 'color')) {
            return $height - self::SWATCH_PADDING - BoxMetrics::borderWidth($control, 'bottom') - BoxMetrics::lengthOrZero($control, 'padding-bottom');
        }
        $font = Font::pick($control->style);
        if (ControlType::isDropdown($control) && ControlType::hasNativeLook($control)) {
            $fontSize = $control->style['font-size'];

            return ($height - self::contentHeight($font, $fontSize)) / 2 + round($font->ascent * $fontSize);
        }
        $lineHeight = TextStyle::lineHeight($control->style, $font);

        return ($height - $lineHeight) / 2 + TextStyle::ascent($control->style, $font, $lineHeight);
    }

    public static function contentHeight(Font $font, float $fontSize): float
    {
        return round($font->ascent * $fontSize) + round($font->descent * $fontSize);
    }

    public static function of(Node $control): string
    {
        return match (true) {
            $control->tag === 'textarea' => FormControl::value($control),
            $control->tag === 'select' => trim(FormControl::selectedOption($control)?->textContent() ?? ''),
            default => $control->attribute('value') ?? self::DEFAULT_LABELS[FormControl::type($control)] ?? '',
        };
    }

    public static function ofOption(Node $option): string
    {
        return ($option->parent?->tag === 'optgroup' ? self::GROUP_INDENT : '') . trim($option->textContent());
    }
}
