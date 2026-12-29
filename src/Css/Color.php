<?php

declare(strict_types=1);

namespace Phpromium\Css;

final class Color
{
    private const MAX_PARSED = 20000;
    private const FUNCTION = '/^(rgb|hsl|hwb|lab|lch|oklab|oklch|color|color-mix)a?\((.*)\)$/s';

    /** @var array<string,?array{int,int,int,float}> */
    private static array $parsed = [];

    /** @return ?array{int,int,int,float} */
    public static function parse(string $value): ?array
    {
        if (!array_key_exists($value, self::$parsed)) {
            if (count(self::$parsed) > self::MAX_PARSED) {
                self::$parsed = [];
            }
            self::$parsed[$value] = self::parseNormalized(strtolower(trim($value)));
        }

        return self::$parsed[$value];
    }

    public static function isValid(string $value): bool
    {
        return self::parse($value) !== null
            || in_array(strtolower(trim($value)), ['transparent', 'currentcolor'], true)
            || stripos($value, 'light-dark(') === 0;
    }

    /** @return ?array{int,int,int,float} */
    private static function parseNormalized(string $value): ?array
    {
        if (isset(NamedColors::RGB[$value])) {
            $rgb = NamedColors::RGB[$value];
            return [$rgb >> 16, $rgb >> 8 & 255, $rgb & 255, 1.0];
        }
        if (($value[0] ?? '') === '#') {
            return self::parseHexadecimal(substr($value, 1));
        }
        if (!preg_match(self::FUNCTION, $value, $match)) {
            return null;
        }

        return $match[1] === 'color-mix' ? ColorMixer::mix($match[2]) : ColorFunction::parse($match[1], $match[2]);
    }

    /** @return ?array{int,int,int,float} */
    private static function parseHexadecimal(string $digits): ?array
    {
        if (strspn($digits, '0123456789abcdef') !== strlen($digits)) {
            return null;
        }
        if (strlen($digits) < 5) {
            $digits = preg_replace('/./', '$0$0', $digits);
        }
        if (strlen($digits) !== 6 && strlen($digits) !== 8) {
            return null;
        }
        $channels = array_map(hexdec(...), str_split($digits, 2));
        $alpha = isset($channels[3]) ? $channels[3] / 255 : 1.0;

        return [$channels[0], $channels[1], $channels[2], (float) $alpha];
    }
}
