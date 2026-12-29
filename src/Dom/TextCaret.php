<?php

declare(strict_types=1);

namespace Phpromium\Dom;

use WeakMap;

final class TextCaret
{
    /** @var ?WeakMap<Node,array{string,int,int}> value, caret and the other end of the selection */
    private static ?WeakMap $places = null;

    public static function place(Node $field, int $offset, ?int $anchor = null): void
    {
        self::$places ??= new WeakMap();
        $value = FormControl::value($field);
        $length = strlen($value);
        $offset = max(0, min($offset, $length));
        self::$places[$field] = [$value, $offset, max(0, min($anchor ?? $offset, $length))];
    }

    /** @return array{int,int} */
    private static function ends(Node $field): array
    {
        $value = FormControl::value($field);
        $place = self::$places[$field] ?? null;

        return $place !== null && $place[0] === $value ? [$place[1], $place[2]] : [strlen($value), strlen($value)];
    }

    public static function offset(Node $field): int
    {
        return self::ends($field)[0];
    }

    public static function anchor(Node $field): int
    {
        return self::ends($field)[1];
    }

    /** @return array{int,int} */
    public static function range(Node $field): array
    {
        $ends = self::ends($field);

        return [min($ends), max($ends)];
    }

    public static function selectedText(Node $field): string
    {
        [$start, $end] = self::range($field);

        return substr(FormControl::value($field), $start, $end - $start);
    }

    /** @return array{string,string} the text around the selection */
    public static function surroundings(Node $field): array
    {
        $value = FormControl::value($field);
        [$start, $end] = self::range($field);

        return [substr($value, 0, $start), substr($value, $end)];
    }

    /** @return array{string,string} */
    public static function split(Node $field): array
    {
        $value = FormControl::value($field);
        $offset = self::offset($field);

        return [substr($value, 0, $offset), substr($value, $offset)];
    }

    public static function moveBy(Node $field, int $direction, bool $isExtending = false): void
    {
        [$start, $end] = self::range($field);
        if ($start !== $end && !$isExtending) {
            self::place($field, $direction < 0 ? $start : $end);
            return;
        }
        [$before, $after] = self::split($field);
        $step = $direction < 0 ? -strlen(self::lastCharacter($before)) : strlen(self::firstCharacter($after));
        self::place($field, strlen($before) + $step, $isExtending ? self::anchor($field) : null);
    }

    public static function moveToLineEdge(Node $field, bool $isEnd, bool $isExtending = false): void
    {
        [$before, $after] = self::split($field);
        $lineStart = strrpos($before, "\n");
        $offset = $isEnd ? strlen($before) + strcspn($after, "\n") : ($lineStart === false ? 0 : $lineStart + 1);
        self::place($field, $offset, $isExtending ? self::anchor($field) : null);
    }

    public static function selectAll(Node $field): void
    {
        self::place($field, strlen(FormControl::value($field)), 0);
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
