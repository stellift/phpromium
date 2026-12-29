<?php

declare(strict_types=1);

namespace Phpromium\Js\Runtime;

final class UnicodeNormalizer
{
    private const HANGUL_BASE = 0xAC00;
    private const HANGUL_VOWELS = 21;
    private const HANGUL_TAILS = 28;

    /** @var ?array<string,string> */
    private static ?array $decompositions = null;
    /** @var ?array<string,string> */
    private static ?array $compositions = null;

    public static function decompose(string $text): string
    {
        if (Strings::isAscii($text)) {
            return $text;
        }
        self::$decompositions ??= self::load(CanonicalDecompositions::ONE_WAY) + self::load(CanonicalDecompositions::REVERSIBLE);
        do {
            $previous = $text;
            $text = strtr($text, self::$decompositions);
        } while ($text !== $previous);

        return preg_replace_callback('/[\xEA-\xED][\x80-\xBF]{2}/', self::decomposeHangul(...), $text);
    }

    public static function compose(string $text): string
    {
        if (Strings::isAscii($text)) {
            return $text;
        }
        self::$compositions ??= array_flip(self::load(CanonicalDecompositions::REVERSIBLE));
        $text = self::decompose($text);
        do {
            $previous = $text;
            $text = strtr($text, self::$compositions);
        } while ($text !== $previous);

        return preg_replace_callback('/(\xE1\x84[\x80-\x92])(\xE1\x85[\xA1-\xB5])(\xE1(?:\x86[\xA8-\xBF]|\x87[\x80-\x82]))?/', self::composeHangul(...), $text);
    }

    public static function stripMarks(string $text): string
    {
        return Strings::isAscii($text) ? $text : preg_replace('/\xCC[\x80-\xBF]|\xCD[\x80-\xAF]/', '', self::decompose($text));
    }

    /** @return array<string,string> */
    private static function load(string $table): array
    {
        $entries = [];
        foreach (explode(' ', trim($table)) as $entry) {
            $characters = array_map(static fn(string $code) => Strings::fromCodePoint(hexdec($code)), explode('.', $entry));
            $entries[array_shift($characters)] = implode('', $characters);
        }

        return $entries;
    }

    private static function decomposeHangul(array $match): string
    {
        $index = Strings::codePoint($match[0]) - self::HANGUL_BASE;
        if ($index < 0 || $index >= 19 * self::HANGUL_VOWELS * self::HANGUL_TAILS) {
            return $match[0];
        }
        $tail = $index % self::HANGUL_TAILS;
        $syllable = intdiv($index, self::HANGUL_TAILS);

        return Strings::fromCodePoint(0x1100 + intdiv($syllable, self::HANGUL_VOWELS))
            . Strings::fromCodePoint(0x1161 + $syllable % self::HANGUL_VOWELS)
            . ($tail === 0 ? '' : Strings::fromCodePoint(0x11A7 + $tail));
    }

    private static function composeHangul(array $match): string
    {
        $lead = Strings::codePoint($match[1]) - 0x1100;
        $vowel = Strings::codePoint($match[2]) - 0x1161;
        $tail = isset($match[3]) ? Strings::codePoint($match[3]) - 0x11A7 : 0;

        return Strings::fromCodePoint(self::HANGUL_BASE + ($lead * self::HANGUL_VOWELS + $vowel) * self::HANGUL_TAILS + $tail);
    }
}
