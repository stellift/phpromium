<?php

declare(strict_types=1);

namespace Phpromium\Css;

final class ColorScheme
{
    public const LIGHT = 'light';
    public const DARK = 'dark';

    private static string $current = self::LIGHT;

    public static function current(): string
    {
        return self::$current;
    }

    /** @param self::LIGHT|self::DARK $scheme */
    public static function set(string $scheme): void
    {
        self::$current = $scheme === self::DARK ? self::DARK : self::LIGHT;
    }
}
