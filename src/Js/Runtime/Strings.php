<?php

declare(strict_types=1);

namespace Phpromium\Js\Runtime;

final class Strings
{
    private static string $lastText = '';
    private static bool $lastIsAscii = true;
    private static ?string $lastUtf16 = null;
    private static ?UnitOffsets $lastOffsets = null;

    public static function fromCodePoint(int $code): string
    {
        return match (true) {
            $code < 0x80 => chr($code),
            $code < 0x800 => chr(0xC0 | $code >> 6) . chr(0x80 | $code & 0x3F),
            $code < 0x10000 => chr(0xE0 | $code >> 12) . chr(0x80 | $code >> 6 & 0x3F) . chr(0x80 | $code & 0x3F),
            default => chr(0xF0 | $code >> 18 & 7) . chr(0x80 | $code >> 12 & 0x3F) . chr(0x80 | $code >> 6 & 0x3F) . chr(0x80 | $code & 0x3F),
        };
    }

    public static function isAscii(string $text): bool
    {
        if ($text !== self::$lastText) {
            self::$lastText = $text;
            self::$lastIsAscii = !preg_match('/[\x80-\xff]/', $text);
            self::$lastUtf16 = self::$lastOffsets = null;
        }

        return self::$lastIsAscii;
    }

    public static function toWellFormed(string $text): string
    {
        if (!str_contains($text, "\xED")) {
            return $text;
        }
        $joined = preg_replace_callback(
            '/\xED([\xA0-\xAF])([\x80-\xBF])\xED([\xB0-\xBF])([\x80-\xBF])/',
            static fn(array $match) => self::fromCodePoint(0x10000 + ((self::codePoint(substr($match[0], 0, 3)) & 0x3FF) << 10) + (self::codePoint(substr($match[0], 3)) & 0x3FF)),
            $text,
        );

        return preg_replace('/\xED[\xA0-\xBF][\x80-\xBF]/', "\u{FFFD}", $joined);
    }

    public static function repair(string $bytes): string
    {
        $valid = '[\x00-\x7F]|[\xC2-\xDF][\x80-\xBF]|\xE0[\xA0-\xBF][\x80-\xBF]|[\xE1-\xEC\xEE\xEF][\x80-\xBF]{2}|\xED[\x80-\x9F][\x80-\xBF]'
            . '|\xF0[\x90-\xBF][\x80-\xBF]{2}|[\xF1-\xF3][\x80-\xBF]{3}|\xF4[\x80-\x8F][\x80-\xBF]{2}';
        $truncated = '\xE0[\xA0-\xBF]|[\xE1-\xEC\xEE\xEF][\x80-\xBF]|\xED[\x80-\x9F]|\xF0[\x90-\xBF][\x80-\xBF]?|[\xF1-\xF3][\x80-\xBF]{1,2}|\xF4[\x80-\x8F][\x80-\xBF]?';

        return preg_replace_callback("/((?:$valid)++)|$truncated|./s", static fn(array $match) => ($match[1] ?? '') !== '' ? $match[1] : "\u{FFFD}", $bytes);
    }

    public static function fromLatin1(string $bytes): string
    {
        return preg_replace_callback('/[\x80-\xff]/', static fn(array $match) => self::fromCodePoint(ord($match[0])), $bytes);
    }

    public static function length(string $text): int
    {
        return self::isAscii($text) ? strlen($text) : self::offsets($text)->length();
    }

    public static function at(string $text, int $index): ?string
    {
        if ($index < 0) {
            return null;
        }
        if (self::isAscii($text)) {
            return $text[$index] ?? null;
        }
        $unit = self::unitAt($text, $index);

        return $unit === null ? null : self::fromCodePoint($unit);
    }

    public static function unitAt(string $text, int $index): ?int
    {
        if ($index < 0) {
            return null;
        }
        if (self::isAscii($text)) {
            return isset($text[$index]) ? ord($text[$index]) : null;
        }
        $utf16 = self::utf16($text);

        return isset($utf16[2 * $index + 1]) ? ord($utf16[2 * $index]) << 8 | ord($utf16[2 * $index + 1]) : null;
    }

    public static function slice(string $text, int $start, int $end): string
    {
        if ($end <= $start) {
            return '';
        }
        if (self::isAscii($text)) {
            return substr($text, $start, $end - $start);
        }

        return self::fromUtf16(substr(self::utf16($text), 2 * $start, 2 * ($end - $start)));
    }

    public static function indexOf(string $text, string $search, int $from = 0): int
    {
        $offset = self::toByteOffset($text, $from);
        $found = $offset > strlen($text) ? false : strpos($text, $search, $offset);

        return $found === false ? -1 : self::toUnitOffset($text, $found);
    }

    public static function lastIndexOf(string $text, string $search): int
    {
        $found = strrpos($text, $search);

        return $found === false ? -1 : self::toUnitOffset($text, $found);
    }

    public static function toByteOffset(string $text, int $units): int
    {
        return self::isAscii($text) ? $units : self::offsets($text)->toBytes($units);
    }

    public static function toUnitOffset(string $text, int $bytes): int
    {
        return self::isAscii($text) ? $bytes : self::offsets($text)->toUnits($bytes);
    }

    /** @return list<string> */
    public static function characters(string $text): array
    {
        if ($text === '') {
            return [];
        }
        if (self::isAscii($text)) {
            return str_split($text);
        }
        preg_match_all('/[\x00-\x7f]|[\xc0-\xff][\x80-\xbf]*/', $text, $matches);

        return $matches[0];
    }

    public static function codePoint(string $character): int
    {
        $first = ord($character[0]);
        if ($first < 0x80) {
            return $first;
        }
        $code = $first & (0x7F >> strlen($character));
        for ($index = 1; $index < strlen($character); $index++) {
            $code = $code << 6 | ord($character[$index]) & 0x3F;
        }

        return $code;
    }

    private static function offsets(string $text): UnitOffsets
    {
        return self::$lastOffsets ??= new UnitOffsets($text);
    }

    private static function utf16(string $text): string
    {
        if (self::isAscii($text) || self::$lastUtf16 === null) {
            self::$lastUtf16 = self::toUtf16($text);
        }

        return self::$lastUtf16;
    }

    private static function toUtf16(string $text): string
    {
        $result = '';
        foreach (self::characters($text) as $character) {
            $code = self::codePoint($character);
            $result .= $code < 0x10000 ? pack('n', $code) : pack('nn', 0xD7C0 + ($code >> 10), 0xDC00 | $code & 0x3FF);
        }

        return $result;
    }

    public static function fromUtf16(string $utf16): string
    {
        $result = '';
        $units = array_values(unpack('n*', $utf16));
        for ($index = 0, $count = count($units); $index < $count; $index++) {
            $unit = $units[$index];
            $next = $units[$index + 1] ?? 0;
            if (($unit & 0xFC00) === 0xD800 && ($next & 0xFC00) === 0xDC00) {
                $unit = 0x10000 + (($unit & 0x3FF) << 10) + ($next & 0x3FF);
                $index++;
            }
            $result .= self::fromCodePoint($unit);
        }

        return $result;
    }

    public static function changeCase(string $text, bool $toUpper): string
    {
        $converted = $toUpper ? strtoupper($text) : strtolower($text);
        if (self::isAscii($text)) {
            return $converted;
        }

        return preg_replace_callback('/[\xc3-\xd1][\x80-\xbf]/', static fn(array $match) => self::changeLetterCase($match[0], $toUpper), $converted);
    }

    private static function changeLetterCase(string $letter, bool $toUpper): string
    {
        $code = self::codePoint($letter);
        $distance = match (true) {
            $code >= 0xC0 && $code <= 0xFE && $code !== 0xD7 && $code !== 0xF7 && $code !== 0xDF => $code >= 0xE0 ? 32 : -32,
            $code >= 0x391 && $code <= 0x3C9 && $code !== 0x3C2 => $code >= 0x3B1 ? 32 : -32,
            $code >= 0x410 && $code <= 0x44F => $code >= 0x430 ? 32 : -32,
            $code >= 0x100 && $code <= 0x137 => $code % 2 === 1 ? 1 : -1,
            default => 0,
        };
        $isLower = $distance > 0;

        return $distance !== 0 && $isLower === $toUpper ? self::fromCodePoint($code - $distance) : $letter;
    }
}
