<?php

declare(strict_types=1);

namespace Phpromium\Html;

final class Text
{
    public static function decodeEntities(string $text): string
    {
        return str_contains($text, '&') ? html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8') : $text;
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
        return html_entity_decode('&#' . ord($match[0]) . ';', ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
}
