<?php

declare(strict_types=1);

namespace Phpromium\Css;

final class Color
{
    /** @var array<string,?array{int,int,int,float}> */
    private static array $parsed = [];

    /** @return ?array{int,int,int,float} */
    public static function parse(string $value): ?array
    {
        if (!array_key_exists($value, self::$parsed)) {
            self::$parsed[$value] = self::parseNormalized(strtolower(trim($value)));
        }

        return self::$parsed[$value];
    }

    /** @return ?array{int,int,int,float} */
    private static function parseNormalized(string $value): ?array
    {
        if (isset(NamedColors::RGB[$value])) {
            $rgb = NamedColors::RGB[$value];
            return [$rgb >> 16, $rgb >> 8 & 255, $rgb & 255, 1.0];
        }
        if (preg_match('/^#([0-9a-f]{3,8})$/', $value, $match)) {
            return self::parseHexadecimal($match[1]);
        }
        if (preg_match('/^(rgb|hsl)a?\((.*)\)$/', $value, $match)) {
            return self::parseFunction($match[1], $match[2]);
        }

        return null;
    }

    /** @return ?array{int,int,int,float} */
    private static function parseHexadecimal(string $digits): ?array
    {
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

    /** @return ?array{int,int,int,float} */
    private static function parseFunction(string $model, string $arguments): ?array
    {
        $components = preg_split('~[\s,/]+~', trim($arguments));
        if (count($components) < 3) {
            return null;
        }
        [$first, $second, $third] = $components;
        $channels = $model === 'rgb'
            ? array_map(self::parseRgbChannel(...), [$first, $second, $third])
            : self::convertHslToRgb((float) $first, (float) $second / 100, (float) $third / 100);

        return [...$channels, self::parseAlpha($components[3] ?? '1')];
    }

    private static function parseRgbChannel(string $component): int
    {
        $scale = str_ends_with($component, '%') ? 2.55 : 1;

        return (int) max(0, min(255, (float) $component * $scale));
    }

    private static function parseAlpha(string $component): float
    {
        $divisor = str_ends_with($component, '%') ? 100 : 1;

        return max(0.0, min(1.0, (float) $component / $divisor));
    }

    /** @return array{int,int,int} */
    private static function convertHslToRgb(float $hue, float $saturation, float $lightness): array
    {
        $sector = (fmod($hue, 360) + 360) / 30;
        $amplitude = $saturation * min($lightness, 1 - $lightness);
        $channel = static function (int $shift) use ($sector, $amplitude, $lightness): int {
            $position = fmod($shift + $sector, 12);
            $intensity = $lightness - $amplitude * max(-1, min($position - 3, 9 - $position, 1));
            return max(0, min(255, (int) round(255 * $intensity)));
        };

        return [$channel(0), $channel(8), $channel(4)];
    }
}
