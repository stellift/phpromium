<?php

declare(strict_types=1);

namespace Phpromium\Graphics;

final class WebFontRegistry
{
    /** @var array<string,list<WebFace>> */
    private static array $families = [];
    public private(set) static int $version = 0;

    public static function add(string $family, WebFace $face): void
    {
        self::$families[self::normalize($family)][] = $face;
        self::$version++;
        Font::forgetLoaded();
    }

    public static function clear(): void
    {
        if (self::$families !== []) {
            self::$families = [];
            self::$version++;
            Font::forgetLoaded();
        }
    }

    public static function isEmpty(): bool
    {
        return self::$families === [];
    }

    public static function has(string $family): bool
    {
        return isset(self::$families[self::normalize($family)]);
    }

    /** @return list<WebFace> */
    public static function select(string $family, FontRequest $request): array
    {
        $faces = self::$families[self::normalize($family)] ?? [];
        if ($faces === []) {
            return [];
        }
        $closest = FaceMatcher::closest(array_map(static fn(WebFace $face) => $face->traits, $faces), $request);

        return array_map(static fn(int $index) => $faces[$index], $closest);
    }

    public static function normalize(string $family): string
    {
        return strtolower(trim($family, " \t\r\n\"'"));
    }
}
