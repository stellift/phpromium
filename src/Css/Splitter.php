<?php

declare(strict_types=1);

namespace Phpromium\Css;

final class Splitter
{
    private const SPECIAL = "(\"'\\[{";
    private const PROTECTED = '\\\\.|"(?:[^"\\\\]|\\\\.)*+"|\'(?:[^\'\\\\]|\\\\.)*+\'|(?<nested>[(\[{](?:[^()\[\]{}"\'\\\\]++|\\\\.|"(?:[^"\\\\]|\\\\.)*+"|\'(?:[^\'\\\\]|\\\\.)*+\'|(?&nested))*+[)\]}]?)|[()\[\]{}"\'\\\\]';

    /** @return list<string> */
    public static function split(string $source, string $separator): array
    {
        if (strpbrk($source, self::SPECIAL) !== false) {
            return self::splitOutsideNesting($source, $separator);
        }

        return $separator === ' '
            ? preg_split('/\s+/', trim($source), -1, PREG_SPLIT_NO_EMPTY)
            : array_map(trim(...), explode($separator, $source));
    }

    /** @return list<string> */
    private static function splitOutsideNesting(string $source, string $separator): array
    {
        $excluded = $separator === ' ' ? '\s' : preg_quote($separator, '/');
        $pattern = '/(?:[^' . $excluded . '()\[\]{}"\'\\\\]++|' . self::PROTECTED . ')+/s';
        if (!preg_match_all($pattern, $source, $matches)) {
            return trim($source) === '' ? [] : [trim($source)];
        }

        return array_values(array_filter(array_map(trim(...), $matches[0]), static fn(string $item) => $item !== ''));
    }
}
