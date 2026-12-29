<?php

declare(strict_types=1);

namespace Phpromium\Css;

final class CssString
{
    private const ESCAPE = '/\\\\(?:([0-9a-f]{1,6})\s?|(\r\n|[\n\r\f])|(.))/isu';
    private const REPLACEMENT = "\u{fffd}";

    public static function unescape(string $source): string
    {
        return str_contains($source, '\\')
            ? preg_replace_callback(self::ESCAPE, self::decode(...), $source) ?? stripslashes($source)
            : $source;
    }

    /** @param array<int,string> $match */
    private static function decode(array $match): string
    {
        return $match[1] === '' ? $match[3] ?? '' : self::character((int) hexdec($match[1]));
    }

    private static function character(int $codepoint): string
    {
        return match (true) {
            $codepoint === 0, $codepoint > 0x10ffff, $codepoint >= 0xd800 && $codepoint < 0xe000 => self::REPLACEMENT,
            $codepoint < 0x80 => chr($codepoint),
            $codepoint < 0x800 => chr(0xc0 | $codepoint >> 6) . self::continuation($codepoint),
            $codepoint < 0x10000 => chr(0xe0 | $codepoint >> 12) . self::continuation($codepoint >> 6) . self::continuation($codepoint),
            default => chr(0xf0 | $codepoint >> 18) . self::continuation($codepoint >> 12) . self::continuation($codepoint >> 6) . self::continuation($codepoint),
        };
    }

    private static function continuation(int $bits): string
    {
        return chr(0x80 | $bits & 0x3f);
    }

    public static function unquote(string $source): string
    {
        $source = trim($source);
        $quote = $source[0] ?? '';
        if (($quote === '"' || $quote === "'") && strlen($source) > 1 && str_ends_with($source, $quote)) {
            $source = substr($source, 1, -1);
        }

        return self::unescape($source);
    }
}
