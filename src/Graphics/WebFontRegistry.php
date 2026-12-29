<?php

declare(strict_types=1);

namespace Phpromium\Graphics;

final class WebFontRegistry
{
    /** @var array<string,list<WebFace>> */
    private static array $families = [];

    public static function add(string $family, WebFace $face): void
    {
        self::$families[self::normalize($family)][] = $face;
        Font::forgetLoaded();
    }

    public static function clear(): void
    {
        if (self::$families !== []) {
            self::$families = [];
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
    public static function select(string $family, int $weight, bool $isItalic, float $stretch): array
    {
        $faces = self::$families[self::normalize($family)] ?? [];
        if ($faces === []) {
            return [];
        }
        $best = min(array_map(static fn(WebFace $face) => $face->traits->distance($weight, $isItalic, $stretch), $faces));

        return array_values(array_filter($faces, static fn(WebFace $face) => $face->traits->distance($weight, $isItalic, $stretch) === $best));
    }

    public static function normalize(string $family): string
    {
        return strtolower(trim($family, " \t\r\n\"'"));
    }
}
