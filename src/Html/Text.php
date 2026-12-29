<?php

declare(strict_types=1);

namespace Phpromium\Html;

final class Text
{
    private const NUMERIC_REFERENCE = '/&#(?:x([0-9a-f]{1,8})|(\d{1,10}));?/i';
    private const UNTERMINATED_REFERENCE = '/&(amp|lt|gt|quot|nbsp|copy|reg|laquo|raquo|middot|times|deg|para|sect|cent|pound|yen|euro|uml|acute|cedil|ordf|ordm|sup[123]|frac1[24]|frac34|iexcl|iquest|not|shy|macr|plusmn|micro|divide|szlig|[aeiou](?:acute|grave|circ|uml)|[AEIOU](?:acute|grave|circ|uml)|[ano]tilde|[ANO]tilde|[cC]cedil|aring|Aring|aelig|AElig|oslash|Oslash)(?![;a-zA-Z0-9=])/';

    private const WINDOWS_1252 = [
        0x20AC, 0x81, 0x201A, 0x0192, 0x201E, 0x2026, 0x2020, 0x2021, 0x02C6, 0x2030, 0x0160, 0x2039, 0x0152, 0x8D, 0x017D, 0x8F,
        0x90, 0x2018, 0x2019, 0x201C, 0x201D, 0x2022, 0x2013, 0x2014, 0x02DC, 0x2122, 0x0161, 0x203A, 0x0153, 0x9D, 0x017E, 0x0178,
    ];

    public static function decodeEntities(string $text): string
    {
        if (!str_contains($text, '&')) {
            return $text;
        }
        if (str_contains($text, '&#')) {
            $text = preg_replace_callback(self::NUMERIC_REFERENCE, self::decodeNumber(...), $text) ?? $text;
        }

        return html_entity_decode(preg_replace(self::UNTERMINATED_REFERENCE, '&$1;', $text) ?? $text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    private static function decodeNumber(array $match): string
    {
        $code = $match[1] !== '' ? (int) hexdec($match[1]) : (int) $match[2];

        return match (true) {
            $code === 0x26 => '&amp;',
            $code >= 0x80 && $code <= 0x9F => self::decodeWindows1252([chr($code)]),
            $code === 0, $code > 0x10FFFF, $code >= 0xD800 && $code <= 0xDFFF => "\u{FFFD}",
            default => self::encode($code),
        };
    }

    public static function encode(int $code): string
    {
        return match (true) {
            $code < 0x80 => chr($code),
            $code < 0x800 => chr(0xC0 | $code >> 6) . chr(0x80 | $code & 0x3F),
            $code < 0x10000 => chr(0xE0 | $code >> 12) . chr(0x80 | $code >> 6 & 0x3F) . chr(0x80 | $code & 0x3F),
            default => chr(0xF0 | $code >> 18) . chr(0x80 | $code >> 12 & 0x3F) . chr(0x80 | $code >> 6 & 0x3F) . chr(0x80 | $code & 0x3F),
        };
    }

    public static function toUtf8(string $bytes): string
    {
        if (str_starts_with($bytes, "\xEF\xBB\xBF")) {
            $bytes = substr($bytes, 3);
        }
        if (preg_match('//u', $bytes)) {
            return $bytes;
        }

        return preg_replace_callback('/[\x80-\xff]/', self::decodeWindows1252(...), $bytes);
    }

    private static function decodeWindows1252(array $match): string
    {
        $byte = ord($match[0]);

        return self::encode($byte < 0xA0 ? self::WINDOWS_1252[$byte - 0x80] : $byte);
    }
}
