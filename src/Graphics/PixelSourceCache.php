<?php

declare(strict_types=1);

namespace Phpromium\Graphics;

use Closure;

final class PixelSourceCache
{
    private const MAX_PIXELS = 12_000_000;

    /** @var array<string,PixelSource> */
    private static array $sources = [];
    private static int $pixels = 0;

    /** @param Closure(): PixelSource $create */
    public static function get(string $key, Closure $create): PixelSource
    {
        if (isset(self::$sources[$key])) {
            return self::$sources[$key];
        }
        $source = $create();
        self::$pixels += $source->width() * $source->height();
        if (self::$pixels > self::MAX_PIXELS) {
            self::$sources = [];
            self::$pixels = $source->width() * $source->height();
        }

        return self::$sources[$key] = $source;
    }
}
