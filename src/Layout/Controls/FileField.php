<?php

declare(strict_types=1);

namespace Phpromium\Layout\Controls;

use Phpromium\Dom\Node;
use Phpromium\Graphics\Font;

final class FileField
{
    public const EMPTY_LABEL = 'Nenhum arquivo escolhido';
    public const BUTTON_PADDING = 8;
    public const GAP = 4;
    public const BUTTON_EDGES = 6;

    public static function buttonLabel(Node $control): string
    {
        return $control->attribute('multiple') === null ? 'Escolher arquivo' : 'Escolher arquivos';
    }

    public static function buttonWidth(Node $control, Font $font, float $fontSize): float
    {
        return $font->width(self::buttonLabel($control), $fontSize) + 2 * self::BUTTON_PADDING;
    }

    public static function width(Node $control, Font $font, float $fontSize): float
    {
        return self::buttonWidth($control, $font, $fontSize) + self::GAP + $font->width(self::EMPTY_LABEL, $fontSize);
    }
}
