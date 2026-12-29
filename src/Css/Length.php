<?php

declare(strict_types=1);

namespace Phpromium\Css;

final class Length
{
    private const DIMENSION = '/^([+-]?(?:\d+\.?\d*|\.\d+)(?:e[+-]?\d+)?)([a-z%]*)$/i';
    private const MATH_FUNCTION = '/^(calc|min|max|clamp)\(/';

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

    private static function convertToPixels(float $number, string $unit, float $fontSize, ?float $percentageBase): ?float
    {
        return match ($unit) {
            'px' => $number,
            '' => $number === 0.0 ? 0.0 : null,
            'em' => $number * $fontSize,
            'rem' => $number * 16,
            '%' => $percentageBase === null ? null : $number * $percentageBase / 100,
            'pt' => $number * 4 / 3,
            'vw' => $number * Viewport::$width / 100,
            'vh', 'dvh', 'svh' => $number * Viewport::$height / 100,
            'ex', 'ch' => $number * $fontSize / 2,
            'cm' => $number * 37.8,
            'mm' => $number * 3.78,
            'in' => $number * 96,
            default => null,
        };
    }
}
