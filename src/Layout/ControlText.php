<?php

declare(strict_types=1);

namespace Phpromium\Layout;

use Phpromium\Dom\FormControl;
use Phpromium\Dom\Node;
use Phpromium\Graphics\Font;

final class ControlText
{
    private const DEFAULT_LABELS = ['submit' => 'Enviar', 'reset' => 'Limpar'];
    private const DROPDOWN_ARROW = ' ▼';

    public static function baseline(Node $control, float $height): float
    {
        $font = Font::pick($control->style);
        $lineHeight = TextStyle::lineHeight($control->style, $font);

        return ($height - $lineHeight) / 2 + TextStyle::ascent($control->style, $font, $lineHeight);
    }

    public static function of(Node $control): string
    {
        return match ($control->tag) {
            'textarea' => FormControl::value($control),
            'select' => trim(FormControl::selectedOption($control)?->textContent() ?? '') . self::DROPDOWN_ARROW,
            default => $control->attribute('value') ?? self::DEFAULT_LABELS[FormControl::type($control)] ?? '',
        };
    }
}
