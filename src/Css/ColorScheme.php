<?php

declare(strict_types=1);

namespace Phpromium\Css;

final class ColorScheme
{
    public const LIGHT = 'light';
    public const DARK = 'dark';

    private static string $current = self::LIGHT;

    /** @var array<string,array{bool,bool}> whether each declaration allows light and dark */
    private static array $support = [];

    public static function current(): string
    {
        return self::$current;
    }

    /** @param self::LIGHT|self::DARK $scheme */
    public static function set(string $scheme): void
    {
        self::$current = $scheme === self::DARK ? self::DARK : self::LIGHT;
    }

    public static function usesDark(string $declared): bool
    {
        [$allowsLight, $allowsDark] = self::support($declared);

        return $allowsDark && (self::$current === self::DARK || !$allowsLight);
    }

    public static function followsUser(string $declared): bool
    {
        return self::support($declared) === [true, true];
    }

    /** @return array{bool,bool} */
    private static function support(string $declared): array
    {
        return self::$support[$declared] ??= self::parse(preg_split('/\s+/', strtolower(trim($declared))));
    }

    /**
     * @param list<string> $names
     * @return array{bool,bool}
     */
    private static function parse(array $names): array
    {
        return [in_array(self::LIGHT, $names, true), in_array(self::DARK, $names, true)];
    }
}
