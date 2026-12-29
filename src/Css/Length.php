<?php

declare(strict_types=1);

namespace Phpromium\Css;

final class Length
{
    private const DIMENSION = '/^([+-]?(?:\d+\.?\d*|\.\d+)(?:e[+-]?\d+)?)([a-z%]*)$/i';
    private const MATH_FUNCTION = '/^(?:calc|min|max|clamp|round|mod|rem|abs|sign|hypot|sqrt|pow)\(/i';
    private const DEFAULT_ROOT_FONT_SIZE = 16.0;
    private const NORMAL_LINE_HEIGHT = 1.2;

    public static function resolve(?string $value, float $fontSize, ?float $percentageBase): ?float
    {
        if ($value === null) {
            return null;
        }
        $value = trim($value);
        if (preg_match(self::DIMENSION, $value, $match)) {
            return self::convertToPixels((float) $match[1], strtolower($match[2]), $fontSize, $percentageBase);
        }
        if (preg_match(self::MATH_FUNCTION, $value)) {
            return MathExpression::evaluate($value, $fontSize, $percentageBase);
        }

        return null;
    }

    public static function resolveIndependently(string $value, float $fontSize): ?float
    {
        $rootFontSize = Viewport::$rootFontSize;
        Viewport::$rootFontSize = self::DEFAULT_ROOT_FONT_SIZE;
        try {
            return self::resolve($value, $fontSize, null);
        } finally {
            Viewport::$rootFontSize = $rootFontSize;
        }
    }

    private static function convertToPixels(float $number, string $unit, float $fontSize, ?float $percentageBase): ?float
    {
        return match ($unit) {
            'px' => $number,
            '' => $number === 0.0 ? 0.0 : null,
            'em' => $number * $fontSize,
            'rem' => $number * Viewport::$rootFontSize,
            '%' => $percentageBase === null ? null : $number * $percentageBase / 100,
            'pt' => $number * 4 / 3,
            'pc' => $number * 16,
            'vw', 'dvw', 'svw', 'lvw', 'vi', 'dvi', 'svi', 'lvi', 'cqw', 'cqi' => $number * Viewport::$width / 100,
            'vh', 'dvh', 'svh', 'lvh', 'vb', 'dvb', 'svb', 'lvb', 'cqh', 'cqb' => $number * Viewport::$height / 100,
            'vmin', 'dvmin', 'svmin', 'lvmin', 'cqmin' => $number * min(Viewport::$width, Viewport::$height) / 100,
            'vmax', 'dvmax', 'svmax', 'lvmax', 'cqmax' => $number * max(Viewport::$width, Viewport::$height) / 100,
            'ex', 'ch' => $number * $fontSize / 2,
            'cap' => $number * $fontSize * .7,
            'ic' => $number * $fontSize,
            'lh' => $number * $fontSize * self::NORMAL_LINE_HEIGHT,
            'rlh' => $number * Viewport::$rootFontSize * self::NORMAL_LINE_HEIGHT,
            'cm' => $number * 96 / 2.54,
            'mm' => $number * 96 / 25.4,
            'q' => $number * 96 / 101.6,
            'in' => $number * 96,
            default => null,
        };
    }
}
