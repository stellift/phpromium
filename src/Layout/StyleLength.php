<?php

declare(strict_types=1);

namespace Phpromium\Layout;

use Phpromium\Css\Length;

final class StyleLength
{
    private const MAX_CACHED = 20000;
    private const PIXELS = 0;
    private const PERCENTAGE = 1;
    private const FONT_RELATIVE = 2;
    private const KEYWORD = 3;
    private const COMPLEX = 4;

    /** @var array<string,array{int,float}> */
    private static array $parsed = [];

    public static function resolve(string|float|int|null $value, float $fontSize, ?float $percentageBase): ?float
    {
        if ($value === null || $value === 'auto') {
            return null;
        }
        $value = (string) $value;
        [$kind, $number] = self::$parsed[$value] ?? self::parse($value);

        return match ($kind) {
            self::PIXELS => $number,
            self::PERCENTAGE => $percentageBase === null ? null : $number * $percentageBase / 100,
            self::FONT_RELATIVE => $number * $fontSize,
            self::KEYWORD => null,
            self::COMPLEX => Length::resolve($value, $fontSize, $percentageBase),
        };
    }

    /** @return array{int,float} */
    private static function parse(string $value): array
    {
        if (count(self::$parsed) > self::MAX_CACHED) {
            self::$parsed = [];
        }

        return self::$parsed[$value] = match (true) {
            preg_match('/^\s*([+-]?(?:\d+\.?\d*|\.\d+)(?:e[+-]?\d+)?)(px|%|em)\s*$/i', $value, $match) === 1 => [
                match (strtolower($match[2])) {
                    'px' => self::PIXELS,
                    '%' => self::PERCENTAGE,
                    default => self::FONT_RELATIVE,
                },
                (float) $match[1],
            ],
            preg_match('/^\s*[+-]?0*\.?0+\s*$/', $value) === 1 => [self::PIXELS, 0.0],
            preg_match('/^[a-z-]+$/i', $value) === 1 => [self::KEYWORD, 0.0],
            default => [self::COMPLEX, 0.0],
        };
    }
}
