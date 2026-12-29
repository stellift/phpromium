<?php

declare(strict_types=1);

namespace Phpromium\Css;

use Generator;

final class BlockReader
{
    /** @return Generator<array{string,?string}> */
    public static function read(string $source): Generator
    {
        $length = strlen($source);
        $offset = 0;
        while ($offset < $length) {
            $end = self::findPreludeEnd($source, $offset, $length);
            $prelude = trim(substr($source, $offset, $end - $offset));
            $offset = $end + 1;
            $body = null;
            if ($end < $length && $source[$end] === '{') {
                $close = self::findClosingBrace($source, $offset, $length);
                $body = substr($source, $offset, $close - $offset);
                $offset = $close + 1;
            }
            if ($prelude !== '') {
                yield [$prelude, $body];
            }
        }
    }

    private static function findPreludeEnd(string $source, int $offset, int $length): int
    {
        while (($offset += strcspn($source, "{;\"'(\\", $offset)) < $length) {
            $character = $source[$offset];
            if ($character === '{' || $character === ';') {
                return $offset;
            }
            $offset = $character === '(' ? self::skipParentheses($source, $offset + 1, $length) : self::skipLiteral($source, $offset);
        }

        return $length;
    }

    private static function skipParentheses(string $source, int $offset, int $length): int
    {
        $depth = 1;
        while (($offset += strcspn($source, "()\"'\\", $offset)) < $length) {
            $character = $source[$offset];
            if ($character !== '(' && $character !== ')') {
                $offset = self::skipLiteral($source, $offset);
                continue;
            }
            $offset++;
            $depth += $character === '(' ? 1 : -1;
            if ($depth === 0) {
                return $offset;
            }
        }

        return $length;
    }

    private static function findClosingBrace(string $source, int $offset, int $length): int
    {
        $depth = 1;
        while (($offset += strcspn($source, "{}\"'\\", $offset)) < $length) {
            $character = $source[$offset];
            if ($character !== '{' && $character !== '}') {
                $offset = self::skipLiteral($source, $offset);
                continue;
            }
            $depth += $character === '{' ? 1 : -1;
            if ($depth === 0) {
                return $offset;
            }
            $offset++;
        }

        return $length;
    }

    private static function skipLiteral(string $source, int $offset): int
    {
        $quote = $source[$offset];
        if ($quote === '\\') {
            return $offset + 2;
        }
        $end = $offset + 1;
        while (($end += strcspn($source, "$quote\\\n", $end)) < strlen($source)) {
            if ($source[$end] === $quote) {
                return $end + 1;
            }
            if ($source[$end] === "\n") {
                return $offset + 1;
            }
            $end += 2;
        }

        return $offset + 1;
    }
}
