<?php

declare(strict_types=1);

namespace Phpromium\Layout\Inline;

final class WordSplitter
{
    private const IDEOGRAPH = '\x{1100}-\x{11ff}\x{2e80}-\x{a4cf}\x{ac00}-\x{d7af}\x{f900}-\x{faff}\x{fe30}-\x{fe4f}\x{ff00}-\x{ffef}\x{20000}-\x{3fffd}';
    private const NEVER_FIRST = '\x{3001}\x{3002}\x{ff0c}\x{ff0e}\x{ff01}\x{ff1f}\x{ff09}\x{300d}\x{300f}\x{3011}\x{30fc}\x{3005}!?,.:;)\]}';

    /** @return non-empty-list<string> */
    public static function split(string $word, bool $breaksAnywhere): array
    {
        if ($breaksAnywhere) {
            return self::characters($word) ?: [$word];
        }
        $isAscii = preg_match('/[\x80-\xff]/', $word) !== 1;
        if ($isAscii && !str_contains($word, '-')) {
            return [$word];
        }
        $parts = preg_split('/(?<=[a-z][-\x{2010}])(?=[a-z])/iu', $word, -1, PREG_SPLIT_NO_EMPTY) ?: [$word];
        if ($isAscii) {
            return $parts;
        }
        $pattern = '/(?<=[' . self::IDEOGRAPH . '\x{200b}])(?![' . self::NEVER_FIRST . '])|(?=[' . self::IDEOGRAPH . '])(?![' . self::NEVER_FIRST . '])/u';

        return array_merge(...array_map(static fn(string $part) => preg_split($pattern, $part, -1, PREG_SPLIT_NO_EMPTY) ?: [$part], $parts));
    }

    /** @return list<string> */
    public static function characters(string $text): array
    {
        return preg_split('/(?=\X)/u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: str_split($text);
    }
}
