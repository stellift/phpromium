<?php

declare(strict_types=1);

namespace Phpromium\Platform;

final class Keysym
{
    public const COMPOSE = 0xff20;
    private const UNICODE_OFFSET = 0x1000000;
    private const FIRST_KEYPAD_CHARACTER = 0xffaa;
    private const LAST_KEYPAD_CHARACTER = 0xffb9;
    private const KEYPAD_OFFSET = 0xff80;
    private const FIRST_CURRENCY = 0x20a0;
    private const LAST_CURRENCY = 0x20ac;
    private const LATIN = [0x1a3 => 0x141, 0x1b3 => 0x142, 0x3bd => 0x14a, 0x3bf => 0x14b, 0x13bc => 0x152, 0x13bd => 0x153, 0x13be => 0x178];
    private const PUNCTUATION = [
        0xaa9 => 0x2014, 0xaaa => 0x2013, 0xaae => 0x2026, 0xac9 => 0x2122, 0xad0 => 0x2018, 0xad1 => 0x2019, 0xad2 => 0x201c, 0xad3 => 0x201d, 0xae6 => 0x2022,
        0xafd => 0x201a, 0xafe => 0x201e, 0x8fb => 0x2190, 0x8fc => 0x2191, 0x8fd => 0x2192, 0x8fe => 0x2193,
    ];

    public static function of(int $codepoint): int
    {
        return $codepoint < 0x100 ? $codepoint : self::UNICODE_OFFSET + $codepoint;
    }

    public static function isKeypadCharacter(int $keysym): bool
    {
        return $keysym >= self::FIRST_KEYPAD_CHARACTER && $keysym <= self::LAST_KEYPAD_CHARACTER;
    }

    public static function isModifier(int $keysym): bool
    {
        return $keysym >= 0xffe1 && $keysym <= 0xffee || $keysym >= 0xfe01 && $keysym <= 0xfe13 || $keysym === 0xff7e || $keysym === 0xff7f;
    }

    public static function codepoint(int $keysym): ?int
    {
        return match (true) {
            $keysym >= 0x20 && $keysym < 0x7f, $keysym >= 0xa0 && $keysym < 0x100 => $keysym,
            $keysym > self::UNICODE_OFFSET => $keysym - self::UNICODE_OFFSET,
            default => null,
        };
    }

    public static function simplify(int $keysym): int
    {
        $codepoint = self::LATIN[$keysym] ?? self::PUNCTUATION[$keysym] ?? match (true) {
            self::isKeypadCharacter($keysym) => $keysym - self::KEYPAD_OFFSET,
            $keysym >= self::FIRST_CURRENCY && $keysym <= self::LAST_CURRENCY => $keysym,
            default => null,
        };

        return $codepoint === null ? $keysym : self::of($codepoint);
    }
}
