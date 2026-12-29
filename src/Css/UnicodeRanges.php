<?php

declare(strict_types=1);

namespace Phpromium\Css;

final class UnicodeRanges
{
    /** @param array<int,mixed> $codepoints */
    public static function includeAny(string $ranges, array $codepoints): bool
    {
        if ($ranges === '') {
            return true;
        }
        preg_match_all('/u\+([0-9a-f?]+)(?:-([0-9a-f]+))?/i', $ranges, $matches, PREG_SET_ORDER);
        foreach ($matches as $match) {
            $start = hexdec(str_replace('?', '0', $match[1]));
            $end = hexdec($match[2] ?? str_replace('?', 'f', $match[1]));
            if (array_any($codepoints, static fn(mixed $_, int $codepoint) => $codepoint >= $start && $codepoint <= $end)) {
                return true;
            }
        }

        return false;
    }
}
