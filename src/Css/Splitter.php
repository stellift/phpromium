<?php

declare(strict_types=1);

namespace Phpromium\Css;

final class Splitter
{
    private const WHITESPACE = " \t\r\n\f";

    /** @return list<string> */
    public static function split(string $source, string $separator): array
    {
        if (str_contains($source, '(')) {
            return self::splitOutsideParentheses($source, $separator);
        }

        return $separator === ' '
            ? preg_split('/\s+/', trim($source), -1, PREG_SPLIT_NO_EMPTY)
            : array_map(trim(...), explode($separator, $source));
    }

    /** @return list<string> */
    private static function splitOutsideParentheses(string $source, string $separator): array
    {
        $separators = $separator === ' ' ? self::WHITESPACE : $separator;
        $items = [];
        $depth = 0;
        $start = 0;
        $length = strlen($source);
        for ($offset = 0; $offset < $length; $offset++) {
            $character = $source[$offset];
            if ($character === '(') {
                $depth++;
            } elseif ($character === ')') {
                $depth--;
            } elseif ($depth <= 0 && str_contains($separators, $character)) {
                $items[] = trim(substr($source, $start, $offset - $start));
                $start = $offset + 1;
            }
        }
        $items[] = trim(substr($source, $start));

        return array_values(array_filter($items, static fn(string $item) => $item !== ''));
    }
}
