<?php

declare(strict_types=1);

namespace Phpromium\Graphics\Cff;

final class CffDictionary
{
    public const CHARSTRINGS = 17;
    public const PRIVATE = 18;
    public const SUBROUTINES = 19;
    public const VARIATION_STORE = 24;
    public const FONT_MATRIX = 1207;
    public const FONT_ARRAY = 1236;
    public const FONT_SELECT = 1237;
    private const ESCAPE = 12;
    private const LAST_OPERATOR = 24;
    private const REAL_CHARACTERS = ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9', '.', 'E', 'E-', '', '-', ''];

    /** @return array<int,list<int|float>> */
    public static function parse(string $data): array
    {
        $entries = [];
        $operands = [];
        for ($offset = 0, $length = strlen($data); $offset < $length;) {
            $byte = ord($data[$offset++]);
            if ($byte <= self::LAST_OPERATOR) {
                $operator = $byte === self::ESCAPE ? 1200 + ord($data[$offset++] ?? "\0") : $byte;
                $entries[$operator] = $operands;
                $operands = [];
            } elseif ($byte === 30) {
                $operands[] = self::readReal($data, $offset);
            } else {
                $operands[] = self::readInteger($data, $offset, $byte);
            }
        }

        return $entries;
    }

    private static function readInteger(string $data, int &$offset, int $byte): int
    {
        $next = static function () use ($data, &$offset): int {
            return ord($data[$offset++] ?? "\0");
        };
        $value = match (true) {
            $byte === 28 => $next() << 8 | $next(),
            $byte === 29 => $next() << 24 | $next() << 16 | $next() << 8 | $next(),
            $byte < 247 => $byte - 139,
            $byte < 251 => ($byte - 247) * 256 + $next() + 108,
            default => -($byte - 251) * 256 - $next() - 108,
        };

        return match (true) {
            $byte === 28 && $value > 0x7fff => $value - 0x10000,
            $byte === 29 && $value > 0x7fffffff => $value - 0x100000000,
            default => $value,
        };
    }

    private static function readReal(string $data, int &$offset): float
    {
        $text = '';
        while (isset($data[$offset])) {
            $byte = ord($data[$offset++]);
            if ($byte >> 4 === 15) {
                break;
            }
            $text .= self::REAL_CHARACTERS[$byte >> 4];
            if (($byte & 15) === 15) {
                break;
            }
            $text .= self::REAL_CHARACTERS[$byte & 15];
        }

        return (float) $text;
    }
}
