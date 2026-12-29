<?php

declare(strict_types=1);

namespace Phpromium\Css;

use Generator;

final class RuleParser
{
    private const MAX_DEPTH = 8;

    /** @return Generator<StyleRule> */
    public static function parse(string $css): Generator
    {
        return self::parseRules(preg_replace('~/\*.*?(\*/|$)~s', '', $css) ?? '', 0);
    }

    /** @return Generator<StyleRule> */
    private static function parseRules(string $source, int $depth): Generator
    {
        if ($depth > self::MAX_DEPTH) {
            return;
        }
        foreach (self::readBlocks($source) as [$prelude, $body]) {
            if ($prelude[0] !== '@') {
                yield from self::parseStyleRules($prelude, $body);
            } elseif (self::isActiveGroup($prelude)) {
                yield from self::parseRules($body, $depth + 1);
            }
        }
    }

    /** @return Generator<array{string,string}> */
    private static function readBlocks(string $source): Generator
    {
        $length = strlen($source);
        $offset = 0;
        while (($end = $offset + strcspn($source, '{;', $offset)) < $length) {
            $prelude = trim(substr($source, $offset, $end - $offset));
            $offset = $end + 1;
            if ($source[$end] === ';') {
                continue;
            }
            $close = self::findClosingBrace($source, $offset);
            $body = substr($source, $offset, $close - $offset);
            $offset = min($close + 1, $length);
            if ($prelude !== '') {
                yield [$prelude, $body];
            }
        }
    }

    private static function findClosingBrace(string $source, int $offset): int
    {
        $length = strlen($source);
        $depth = 1;
        while (($offset += strcspn($source, '{}', $offset)) < $length) {
            $depth += $source[$offset] === '{' ? 1 : -1;
            if ($depth === 0) {
                break;
            }
            $offset++;
        }

        return $offset;
    }

    private static function isActiveGroup(string $prelude): bool
    {
        if (preg_match('/^@media\b(.*)/is', $prelude, $match)) {
            return MediaQuery::matches($match[1]);
        }

        return (bool) preg_match('/^@(layer|supports(?!\s+not))\b/i', $prelude);
    }

    /** @return Generator<StyleRule> */
    private static function parseStyleRules(string $prelude, string $body): Generator
    {
        $declarations = Declaration::parseBlock($body);
        if ($declarations === []) {
            return;
        }
        foreach (Splitter::split($prelude, ',') as $source) {
            $selector = SelectorParser::parse($source);
            if ($selector !== null) {
                yield new StyleRule($selector, $declarations);
            }
        }
    }
}
