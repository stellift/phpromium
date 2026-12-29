<?php

declare(strict_types=1);

namespace Phpromium\Compression;

final class LiteralContext
{
    private const ASCII_CLASSES = [
        0, 0, 0, 0, 0, 0, 0, 0, 0, 4, 4, 0, 0, 4, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0,
        8, 12, 16, 12, 12, 20, 12, 16, 24, 28, 12, 12, 32, 12, 36, 12, 44, 44, 44, 44, 44, 44, 44, 44, 44, 44, 32, 32, 24, 40, 28, 12,
        12, 48, 52, 52, 52, 48, 52, 52, 52, 48, 52, 52, 52, 52, 52, 48, 52, 52, 52, 52, 52, 48, 52, 52, 52, 52, 52, 24, 12, 28, 12, 12,
        12, 56, 60, 60, 60, 56, 60, 60, 60, 56, 60, 60, 60, 60, 60, 56, 60, 60, 60, 60, 60, 56, 60, 60, 60, 60, 60, 24, 12, 28, 12, 0,
    ];

    /** @var array<int,array{list<int>,list<int>}> */
    private static array $tables = [];

    /** @return array{list<int>,list<int>} context parts from the last byte and from the one before it */
    public static function tables(int $mode): array
    {
        return self::$tables[$mode] ??= match ($mode) {
            0 => [array_map(static fn(int $byte) => $byte & 63, range(0, 255)), array_fill(0, 256, 0)],
            1 => [array_map(static fn(int $byte) => $byte >> 2, range(0, 255)), array_fill(0, 256, 0)],
            2 => [array_map(self::textClass(...), range(0, 255)), array_map(self::previousTextClass(...), range(0, 255))],
            default => [array_map(static fn(int $byte) => self::magnitude($byte) << 3, range(0, 255)), array_map(self::magnitude(...), range(0, 255))],
        };
    }

    private static function textClass(int $byte): int
    {
        return match (true) {
            $byte < 128 => self::ASCII_CLASSES[$byte],
            $byte < 192 => $byte & 1,
            default => 2 + ($byte & 1),
        };
    }

    private static function previousTextClass(int $byte): int
    {
        return match (true) {
            $byte >= 224 => 2,
            $byte >= 127, $byte <= 32 => 0,
            $byte >= 48 && $byte <= 57, $byte >= 65 && $byte <= 90 => 2,
            $byte >= 97 && $byte <= 122 => 3,
            default => 1,
        };
    }

    private static function magnitude(int $byte): int
    {
        return match (true) {
            $byte === 0 => 0,
            $byte < 16 => 1,
            $byte < 64 => 2,
            $byte < 128 => 3,
            $byte < 192 => 4,
            $byte < 240 => 5,
            $byte < 255 => 6,
            default => 7,
        };
    }
}
