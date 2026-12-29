<?php

declare(strict_types=1);

namespace Phpromium\Css;

final class ColorSpace
{
    private const PREDEFINED = ['srgb', 'srgb-linear', 'display-p3', 'xyz', 'xyz-d65', 'xyz-d50', 'a98-rgb', 'rec2020', 'prophoto-rgb'];
    private const LAB_EPSILON = 216 / 24389;
    private const LAB_KAPPA = 24389 / 27;
    private const WHITE_D50 = [.96422, 1.0, .82521];
    private const XYZ_TO_LINEAR = [[3.2409699, -1.5373832, -.4986108], [-.9692436, 1.8759675, .0415551], [.0556301, -.2039770, 1.0569715]];
    private const LINEAR_TO_XYZ = [[.4123908, .3575843, .1804808], [.2126390, .7151687, .0721923], [.0193308, .1191948, .9505322]];
    private const P3_TO_LINEAR = [[1.2249402, -.2249402, 0], [-.0420570, 1.0420570, 0], [-.0196376, -.0786361, 1.0982736]];
    private const D50_TO_D65 = [[.9555766, -.0230393, .0631636], [-.0282895, 1.0099416, .0210077], [.0122982, -.0204830, 1.3299098]];
    private const D65_TO_D50 = [[1.0478112, .0228866, -.0501270], [.0295424, .9904844, -.0170491], [-.0092345, .0150436, .7521316]];

    public static function isPredefined(string $space): bool
    {
        return in_array($space, self::PREDEFINED, true);
    }

    /**
     * @param array{float,float,float} $channels
     * @return array{int,int,int,float}
     */
    public static function toRgb(string $space, array $channels, float $alpha): array
    {
        [$red, $green, $blue] = match ($space) {
            'rgb' => array_map(static fn(float $channel) => $channel / 255, $channels),
            'hsl' => self::hslToSrgb(...$channels),
            'hwb' => self::hwbToSrgb(...$channels),
            'lab' => self::labToSrgb(...$channels),
            'lch' => self::labToSrgb(...self::fromPolar(...$channels)),
            'oklab' => self::oklabToSrgb(...$channels),
            'oklch' => self::oklabToSrgb(...self::fromPolar(...$channels)),
            'srgb-linear' => self::encode($channels),
            'display-p3' => self::encode(self::multiply(self::P3_TO_LINEAR, self::decode($channels))),
            'xyz', 'xyz-d65' => self::encode(self::multiply(self::XYZ_TO_LINEAR, $channels)),
            'xyz-d50' => self::encode(self::multiply(self::XYZ_TO_LINEAR, self::multiply(self::D50_TO_D65, $channels))),
            default => $channels,
        };

        return [self::toByte($red), self::toByte($green), self::toByte($blue), $alpha];
    }

    private static function toByte(float $channel): int
    {
        return (int) round(255 * max(0.0, min(1.0, $channel)));
    }

    /**
     * @param array{int,int,int,float} $color
     * @return array{float,float,float}
     */
    public static function fromRgb(string $space, array $color): array
    {
        $channels = [$color[0] / 255, $color[1] / 255, $color[2] / 255];

        return match ($space) {
            'rgb' => [(float) $color[0], (float) $color[1], (float) $color[2]],
            'hsl' => self::srgbToHsl(...$channels),
            'hwb' => [self::srgbToHsl(...$channels)[0], 100 * min($channels), 100 * (1 - max($channels))],
            'lab' => self::srgbToLab($channels),
            'lch' => self::toPolar(...self::srgbToLab($channels)),
            'oklab' => self::srgbToOklab($channels),
            'oklch' => self::toPolar(...self::srgbToOklab($channels)),
            'srgb-linear' => self::decode($channels),
            'xyz', 'xyz-d65' => self::multiply(self::LINEAR_TO_XYZ, self::decode($channels)),
            default => $channels,
        };
    }

    /** @return array{float,float,float} */
    private static function fromPolar(float $lightness, float $chroma, float $hue): array
    {
        return [$lightness, $chroma * cos(deg2rad($hue)), $chroma * sin(deg2rad($hue))];
    }

    /** @return array{float,float,float} */
    private static function toPolar(float $lightness, float $first, float $second): array
    {
        return [$lightness, hypot($first, $second), fmod(rad2deg(atan2($second, $first)) + 360, 360)];
    }

    /**
     * @param array<array{float,float,float}> $matrix
     * @param array{float,float,float} $vector
     * @return array{float,float,float}
     */
    private static function multiply(array $matrix, array $vector): array
    {
        return array_map(static fn(array $row) => $row[0] * $vector[0] + $row[1] * $vector[1] + $row[2] * $vector[2], $matrix);
    }

    /**
     * @param array{float,float,float} $linear
     * @return array{float,float,float}
     */
    private static function encode(array $linear): array
    {
        return array_map(static fn(float $channel) => $channel <= .0031308 ? 12.92 * $channel : 1.055 * $channel ** (1 / 2.4) - .055, $linear);
    }

    /**
     * @param array{float,float,float} $encoded
     * @return array{float,float,float}
     */
    private static function decode(array $encoded): array
    {
        return array_map(static fn(float $channel) => $channel <= .04045 ? $channel / 12.92 : (($channel + .055) / 1.055) ** 2.4, $encoded);
    }

    /** @return array{float,float,float} */
    private static function hslToSrgb(float $hue, float $saturation, float $lightness): array
    {
        $saturation = max(0, min(100, $saturation)) / 100;
        $lightness = max(0, min(100, $lightness)) / 100;
        $sector = (fmod($hue, 360) + 360) / 30;
        $amplitude = $saturation * min($lightness, 1 - $lightness);
        $channel = static function (int $shift) use ($sector, $amplitude, $lightness): float {
            $position = fmod($shift + $sector, 12);
            return $lightness - $amplitude * max(-1, min($position - 3, 9 - $position, 1));
        };

        return [$channel(0), $channel(8), $channel(4)];
    }

    /** @return array{float,float,float} */
    private static function srgbToHsl(float $red, float $green, float $blue): array
    {
        $maximum = max($red, $green, $blue);
        $minimum = min($red, $green, $blue);
        $range = $maximum - $minimum;
        $lightness = ($maximum + $minimum) / 2;
        if ($range <= 0) {
            return [0.0, 0.0, 100 * $lightness];
        }
        $hue = match ($maximum) {
            $red => fmod(($green - $blue) / $range + 6, 6),
            $green => ($blue - $red) / $range + 2,
            default => ($red - $green) / $range + 4,
        };

        return [60 * $hue, 100 * $range / (1 - abs(2 * $lightness - 1)), 100 * $lightness];
    }

    /** @return array{float,float,float} */
    private static function hwbToSrgb(float $hue, float $whiteness, float $blackness): array
    {
        $whiteness /= 100;
        $blackness /= 100;
        $total = $whiteness + $blackness;
        if ($total >= 1) {
            return array_fill(0, 3, $whiteness / $total);
        }

        return array_map(static fn(float $channel) => $channel * (1 - $total) + $whiteness, self::hslToSrgb($hue, 100, 50));
    }

    /** @return array{float,float,float} */
    private static function labToSrgb(float $lightness, float $first, float $second): array
    {
        $y = ($lightness + 16) / 116;
        $ratios = array_map(static function (float $root): float {
            $cube = $root ** 3;
            return $cube > self::LAB_EPSILON ? $cube : (116 * $root - 16) / self::LAB_KAPPA;
        }, [$first / 500 + $y, $y, $y - $second / 200]);
        $xyz = array_map(static fn(float $ratio, float $white) => $ratio * $white, $ratios, self::WHITE_D50);

        return self::encode(self::multiply(self::XYZ_TO_LINEAR, self::multiply(self::D50_TO_D65, $xyz)));
    }

    /**
     * @param array{float,float,float} $channels
     * @return array{float,float,float}
     */
    private static function srgbToLab(array $channels): array
    {
        $xyz = self::multiply(self::D65_TO_D50, self::multiply(self::LINEAR_TO_XYZ, self::decode($channels)));
        [$x, $y, $z] = array_map(static function (float $value, float $white): float {
            $ratio = $value / $white;
            return $ratio > self::LAB_EPSILON ? $ratio ** (1 / 3) : (self::LAB_KAPPA * $ratio + 16) / 116;
        }, $xyz, self::WHITE_D50);

        return [116 * $y - 16, 500 * ($x - $y), 200 * ($y - $z)];
    }

    /** @return array{float,float,float} */
    private static function oklabToSrgb(float $lightness, float $first, float $second): array
    {
        $long = ($lightness + .3963377774 * $first + .2158037573 * $second) ** 3;
        $medium = ($lightness - .1055613458 * $first - .0638541728 * $second) ** 3;
        $short = ($lightness - .0894841775 * $first - 1.2914855480 * $second) ** 3;

        return self::encode([
            4.0767416621 * $long - 3.3077115913 * $medium + .2309699292 * $short,
            -1.2684380046 * $long + 2.6097574011 * $medium - .3413193965 * $short,
            -.0041960863 * $long - .7034186147 * $medium + 1.7076147010 * $short,
        ]);
    }

    /**
     * @param array{float,float,float} $channels
     * @return array{float,float,float}
     */
    private static function srgbToOklab(array $channels): array
    {
        [$red, $green, $blue] = self::decode($channels);
        $long = (.4122214708 * $red + .5363325363 * $green + .0514459929 * $blue) ** (1 / 3);
        $medium = (.2119034982 * $red + .6806995451 * $green + .1073969566 * $blue) ** (1 / 3);
        $short = (.0883024619 * $red + .2817188376 * $green + .6299787005 * $blue) ** (1 / 3);

        return [
            .2104542553 * $long + .7936177850 * $medium - .0040720468 * $short,
            1.9779984951 * $long - 2.4285922050 * $medium + .4505937099 * $short,
            .0259040371 * $long + .7827717662 * $medium - .8086757660 * $short,
        ];
    }
}
