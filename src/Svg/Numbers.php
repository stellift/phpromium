<?php

declare(strict_types=1);

namespace Phpromium\Svg;

use Phpromium\Css\Length;

final class Numbers
{
    private const NUMBER = '/[+-]?(?:\d+\.?\d*|\.\d+)(?:[eE][+-]?\d+)?/';
    private const FONT_SIZE = 16.0;

    /** @return list<float> */
    public static function parseList(string $source): array
    {
        preg_match_all(self::NUMBER, $source, $matches);

        return array_map(floatval(...), $matches[0]);
    }

    public static function length(?string $value, float $percentageBase, float $default = 0.0): float
    {
        $value = trim($value ?? '');
        if (is_numeric($value)) {
            return (float) $value;
        }

        return Length::resolve($value, self::FONT_SIZE, $percentageBase) ?? $default;
    }

    public static function fraction(?string $value, float $default): float
    {
        $value = trim($value ?? '');
        if ($value === '' || !is_numeric(rtrim($value, '%'))) {
            return $default;
        }

        return str_ends_with($value, '%') ? (float) $value / 100 : (float) $value;
    }
}
