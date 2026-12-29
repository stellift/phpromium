<?php

declare(strict_types=1);

namespace Phpromium\Dom;

use WeakMap;

final class TextCaret
{
    /** @var ?WeakMap<Node,array{string,int}> */
    private static ?WeakMap $places = null;

    public static function place(Node $field, int $offset): void
    {
        self::$places ??= new WeakMap();
        $value = FormControl::value($field);
        self::$places[$field] = [$value, max(0, min($offset, strlen($value)))];
    }

    public static function offset(Node $field): int
    {
        $value = FormControl::value($field);
        $place = self::$places[$field] ?? null;

        return $place !== null && $place[0] === $value ? $place[1] : strlen($value);
    }

    /** @return array{string,string} */
    public static function split(Node $field): array
    {
        $value = FormControl::value($field);
        $offset = self::offset($field);

        return [substr($value, 0, $offset), substr($value, $offset)];
    }

    public static function moveBy(Node $field, int $direction): void
    {
        [$before, $after] = self::split($field);
        $step = $direction < 0 ? -strlen(self::lastCharacter($before)) : strlen(self::firstCharacter($after));
        self::place($field, strlen($before) + $step);
    }

    public static function moveToLineEdge(Node $field, bool $isEnd): void
    {
        [$before, $after] = self::split($field);
        $lineStart = strrpos($before, "\n");
        self::place($field, $isEnd ? strlen($before) + strcspn($after, "\n") : ($lineStart === false ? 0 : $lineStart + 1));
    }

    public static function firstCharacter(string $text): string
    {
        return preg_match('/^\X/u', $text, $match) ? $match[0] : substr($text, 0, 1);
    }

    public static function lastCharacter(string $text): string
    {
        return preg_match('/\X$/u', substr($text, -64), $match) ? $match[0] : substr($text, -1);
    }
}
