<?php

declare(strict_types=1);

namespace Phpromium\Graphics;

final class PixelBlender
{
    private const MAX_TABLES = 4000;
    private const TABLE_THRESHOLD = 12;
    private const OPAQUE = 256;

    private static string $allBytes = '';
    /** @var array<int,string> */
    private static array $tables = [];

    public static function pixel(int $red, int $green, int $blue): string
    {
        return chr($blue) . chr($green) . chr($red) . "\0";
    }

    /** @param array{int,int,int,int|float} $color */
    public static function tint(string $pixels, array $color, int $weight): string
    {
        [$red, $green, $blue] = $color;
        $count = strlen($pixels) >> 2;
        if ($weight >= self::OPAQUE) {
            return str_repeat(self::pixel($red, $green, $blue), $count);
        }
        if ($count < self::TABLE_THRESHOLD) {
            return self::tintEachPixel($pixels, $red, $green, $blue, $weight);
        }
        if (self::$allBytes === '') {
            self::$allBytes = implode('', array_map(chr(...), range(0, 255)));
        }
        if ($red === $green && $green === $blue) {
            return strtr($pixels, self::$allBytes, self::table($red, $weight));
        }

        return strtr($pixels, self::$allBytes, self::table($blue, $weight)) & str_repeat("\xff\0\0\0", $count)
            | strtr($pixels, self::$allBytes, self::table($green, $weight)) & str_repeat("\0\xff\0\0", $count)
            | strtr($pixels, self::$allBytes, self::table($red, $weight)) & str_repeat("\0\0\xff\0", $count);
    }

    private static function tintEachPixel(string $pixels, int $red, int $green, int $blue, int $weight): string
    {
        for ($offset = 0, $length = strlen($pixels); $offset < $length; $offset += 4) {
            $background = ord($pixels[$offset]);
            $pixels[$offset] = chr($background + (($blue - $background) * $weight + 128 >> 8));
            $background = ord($pixels[$offset + 1]);
            $pixels[$offset + 1] = chr($background + (($green - $background) * $weight + 128 >> 8));
            $background = ord($pixels[$offset + 2]);
            $pixels[$offset + 2] = chr($background + (($red - $background) * $weight + 128 >> 8));
        }

        return $pixels;
    }

    /**
     * @param array{int,int,int,int|float} $color
     * @param list<int> $weights
     */
    public static function tintByWeights(string $pixels, array $color, array $weights): string
    {
        [$red, $green, $blue, $alpha] = $color;
        $offset = 0;
        foreach ($weights as $weight) {
            $weight = (int) ($weight * $alpha + 0.5);
            if ($weight > 0) {
                $background = ord($pixels[$offset]);
                $pixels[$offset] = chr($background + (($blue - $background) * $weight + 128 >> 8));
                $background = ord($pixels[$offset + 1]);
                $pixels[$offset + 1] = chr($background + (($green - $background) * $weight + 128 >> 8));
                $background = ord($pixels[$offset + 2]);
                $pixels[$offset + 2] = chr($background + (($red - $background) * $weight + 128 >> 8));
            }
            $offset += 4;
        }

        return $pixels;
    }

    private static function table(int $component, int $weight): string
    {
        $key = $component << 8 | $weight;
        if (isset(self::$tables[$key])) {
            return self::$tables[$key];
        }
        if (count(self::$tables) >= self::MAX_TABLES) {
            self::$tables = [];
        }
        $table = '';
        for ($background = 0; $background < 256; $background++) {
            $table .= chr($background + (($component - $background) * $weight + 128 >> 8));
        }

        return self::$tables[$key] = $table;
    }
}
