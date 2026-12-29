<?php

declare(strict_types=1);

namespace Phpromium\Graphics\Emoji;

use Phpromium\Graphics\Font;

final class EmojiClusters
{
    private const FIRST = 0x200000;
    private const LEAD_BYTES = "\xf0\xe2\xe3\xef";
    private const KEYCAP = '[0-9#*]\x{fe0f}?\x{20e3}';
    private const FLAG = '\p{Regional_Indicator}{2}';
    private const MEMBER = '(?:\p{Emoji_Modifier}|\x{fe0f}|[\x{e0020}-\x{e007f}]+)?';
    private const SEQUENCE = '\p{Extended_Pictographic}(?!\x{fe0e})' . self::MEMBER . '(?:\x{200d}\p{Extended_Pictographic}' . self::MEMBER . ')*';

    /** @var array<string,?int> */
    private static array $codepoints = [];
    /** @var list<int> */
    private static array $glyphs = [];

    public static function mayBeIn(string $text): bool
    {
        return strpbrk($text, self::LEAD_BYTES) !== false;
    }

    /** @return ?list<int> codepoints with one private number for each emoji, or null without any emoji */
    public static function split(string $text): ?array
    {
        $parts = preg_split('/(' . self::KEYCAP . '|' . self::FLAG . '|' . self::SEQUENCE . ')/u', $text, -1, PREG_SPLIT_DELIM_CAPTURE);
        if ($parts === false || count($parts) === 1) {
            return null;
        }
        $codepoints = [];
        foreach ($parts as $index => $part) {
            $emoji = $index % 2 === 1 ? self::register($part) : null;
            array_push($codepoints, ...($emoji === null ? Font::plainChars($part) : [$emoji]));
        }

        return $codepoints;
    }

    private static function register(string $cluster): ?int
    {
        if (!array_key_exists($cluster, self::$codepoints)) {
            $codepoints = Font::plainChars($cluster);
            $isEmoji = count($codepoints) > 1 || preg_match('/^\p{Emoji_Presentation}/u', $cluster) === 1;
            $glyph = $isEmoji ? EmojiFont::installed()?->glyphOf($codepoints) : null;
            self::$codepoints[$cluster] = $glyph === null ? null : self::FIRST + count(self::$glyphs);
            if ($glyph !== null) {
                self::$glyphs[] = $glyph;
            }
        }

        return self::$codepoints[$cluster];
    }

    public static function glyph(int $codepoint): ?int
    {
        return $codepoint < self::FIRST ? null : self::$glyphs[$codepoint - self::FIRST];
    }
}
