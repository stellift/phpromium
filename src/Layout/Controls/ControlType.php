<?php

declare(strict_types=1);

namespace Phpromium\Layout\Controls;

use Phpromium\Dom\FormControl;
use Phpromium\Dom\Node;

final class ControlType
{
    private const DEFAULT_LIST_ROWS = 4;

    public static function isInput(Node $control, string $type): bool
    {
        return $control->tag === 'input' && FormControl::type($control) === $type;
    }

    public static function isList(Node $control): bool
    {
        return $control->tag === 'select' && ($control->attribute('multiple') !== null || (int) $control->attribute('size') > 1);
    }

    public static function isDropdown(Node $control): bool
    {
        return $control->tag === 'select' && !self::isList($control);
    }

    public static function hasNativeLook(Node $control): bool
    {
        return ($control->style['appearance'] ?? $control->style['-webkit-appearance'] ?? 'auto') !== 'none';
    }

    public static function listRows(Node $list): int
    {
        return (int) $list->attribute('size') ?: self::DEFAULT_LIST_ROWS;
    }
}
