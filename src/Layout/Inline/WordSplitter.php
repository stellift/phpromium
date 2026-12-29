<?php

declare(strict_types=1);

namespace Phpromium\Layout\Inline;

final class WordSplitter
{
    private const IDEOGRAPH = '\x{1100}-\x{11ff}\x{2e80}-\x{a4cf}\x{ac00}-\x{d7af}\x{f900}-\x{faff}\x{fe30}-\x{fe4f}\x{ff00}-\x{ffef}\x{20000}-\x{3fffd}';
    private const OPENING_ASCII = '([{<';
    private const BREAKING_ASCII = '-([{<?';
    private const OPENING = '(\[{<';
    private const SYMBOL_BEFORE_OPENING = '!"#%&)*+,.:;=>\\\\\]|}~\x{b0}';
    private const WORD_START = '\p{L}\p{N}#$%&(*+<=>@\[\\\\^_`{|~';
    private const SYMBOL_BREAKS = '/(?<=\S[-\x{2010}])(?=[' . self::WORD_START . '])|(?<=[?\x{2026}\x{2013}\x{2014}])(?=[' . self::WORD_START . '])|(?<=[' . self::SYMBOL_BEFORE_OPENING . '])(?=[' . self::OPENING . '])|(?<=[^\s(\[{\x{2014}"\'\x{201c}\x{201d}\x{2019}])(?=\x{2014})/u';
    private const NEVER_FIRST = '\x{3001}\x{3002}\x{ff0c}\x{ff0e}\x{ff01}\x{ff1f}\x{ff09}\x{300d}\x{300f}\x{3011}\x{30fc}\x{3005}!?,.:;)\]}';

    /** @return non-empty-list<string> */
    public static function split(string $word, bool $breaksAnywhere): array
    {
        if ($breaksAnywhere) {
            return self::characters($word) ?: [$word];
        }
        if (!self::hasBreaks($word)) {
            return [$word];
        }
        $hasWideCharacters = self::hasWideCharacters($word);
        $parts = preg_split(self::SYMBOL_BREAKS, $word, -1, PREG_SPLIT_NO_EMPTY) ?: [$word];
        if (!$hasWideCharacters) {
            return $parts;
        }
        $pattern = '/(?<=[' . self::IDEOGRAPH . '\x{200b}])(?![' . self::NEVER_FIRST . '])|(?=[' . self::IDEOGRAPH . '])(?![' . self::NEVER_FIRST . '])/u';

        return array_merge(...array_map(static fn(string $part) => preg_split($pattern, $part, -1, PREG_SPLIT_NO_EMPTY) ?: [$part], $parts));
    }

    public static function hasBreaks(string $text): bool
    {
        return strpbrk($text, self::BREAKING_ASCII) !== false || self::hasWideCharacters($text);
    }

    private static function hasWideCharacters(string $text): bool
    {
        return preg_match('/[\xe1-\xf4]/', $text) === 1;
    }

    public static function breaksBetween(string $before, string $after): bool
    {
        if ($before === '' || $after === '') {
            return false;
        }
        [$last, $next] = [$before[-1], $after[0]];
        if ($last < "\x80" && $next < "\x80" && $last !== '-' && $last !== '?' && !str_contains(self::OPENING_ASCII, $next)) {
            return false;
        }
        $first = self::characters($after)[0];
        $parts = self::split(implode('', array_slice(self::characters($before), -2)) . $first, false);

        return count($parts) > 1 && end($parts) === $first;
    }

    /** @return list<string> */
    public static function characters(string $text): array
    {
        return preg_split('/(?=\X)/u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: str_split($text);
    }
}
