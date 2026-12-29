<?php

declare(strict_types=1);

namespace Phpromium\Shell\Icons;

use Phpromium\Graphics\ImageDecoder;
use Phpromium\Graphics\Png;
use RuntimeException;

final class IcoDecoder
{
    private const SIGNATURE = "\0\0\x01\0";
    private const WANTED_SIZE = 32;
    private const MAX_ENTRIES = 32;

    /** @return array{w:int,h:int,rows:list<string>,alpha:bool} */
    public static function decode(string $data): array
    {
        if (!str_starts_with($data, self::SIGNATURE)) {
            return ImageDecoder::decode($data);
        }
        $image = self::pickImage($data);

        return str_starts_with($image, Png::SIGNATURE) ? Png::decode($image) : self::decodeBitmap($image);
    }

    private static function pickImage(string $data): string
    {
        $best = null;
        $bestRank = [INF, 0];
        $count = min(self::MAX_ENTRIES, self::field('v', $data, 4));
        for ($index = 0; $index < $count; $index++) {
            $entry = 6 + 16 * $index;
            $width = self::field('C', $data, $entry) ?: 256;
            $rank = [abs($width - self::WANTED_SIZE), -self::field('v', $data, $entry + 6)];
            if ($rank < $bestRank) {
                $bestRank = $rank;
                $best = substr($data, self::field('V', $data, $entry + 12), self::field('V', $data, $entry + 8));
            }
        }

        return $best ?? throw new RuntimeException('Empty icon');
    }

    private static function field(string $format, string $data, int $offset): int
    {
        $length = ['C' => 1, 'v' => 2, 'V' => 4][$format];

        return strlen($data) >= $offset + $length ? unpack($format, $data, $offset)[1] : throw new RuntimeException('Corrupt icon');
    }

    /** @return array{w:int,h:int,rows:list<string>,alpha:bool} */
    private static function decodeBitmap(string $data): array
    {
        $header = self::field('V', $data, 0);
        $width = self::field('V', $data, 4);
        $height = intdiv(self::field('V', $data, 8), 2);
        $depth = self::field('v', $data, 14);
        if ($width < 1 || $width > 256 || $height < 1 || $height > 256 || !in_array($depth, [1, 4, 8, 24, 32], true) || self::field('V', $data, 16) !== 0) {
            throw new RuntimeException('Unsupported icon');
        }
        $colorCount = $depth > 8 ? 0 : (self::field('V', $data, 32) ?: 1 << $depth);
        $palette = $colorCount === 0 ? [] : str_split(substr($data, $header, 4 * $colorCount), 4);
        $pixels = $header + 4 * $colorCount;
        $stride = intdiv($width * $depth + 31, 32) * 4;
        $maskStride = intdiv($width + 31, 32) * 4;
        $mask = $pixels + $stride * $height;
        $rows = [];
        for ($y = $height - 1; $y >= 0; $y--) {
            $line = str_pad(substr($data, $pixels + $y * $stride, $stride), $stride, "\0");
            $transparent = str_pad(substr($data, $mask + $y * $maskStride, $maskStride), $maskStride, "\0");
            $rows[] = self::row($line, $transparent, $width, $depth, $palette);
        }

        return ['w' => $width, 'h' => $height, 'rows' => $rows, 'alpha' => true];
    }

    /** @param list<string> $palette */
    private static function row(string $line, string $transparent, int $width, int $depth, array $palette): string
    {
        $row = '';
        for ($x = 0; $x < $width; $x++) {
            $color = match ($depth) {
                32 => substr($line, 4 * $x, 4),
                24 => substr($line, 3 * $x, 3) . "\xff",
                default => substr($palette[self::index($line, $x, $depth)] ?? "\0\0\0", 0, 3) . "\xff",
            };
            $isHidden = $depth !== 32 && (ord($transparent[$x >> 3]) >> (7 - ($x & 7)) & 1) === 1;
            $row .= $isHidden ? "\0\0\0\0" : self::toRgba($color);
        }

        return $row;
    }

    private static function index(string $line, int $x, int $depth): int
    {
        $bit = $x * $depth;

        return ord($line[$bit >> 3]) >> (8 - $depth - ($bit & 7)) & (1 << $depth) - 1;
    }

    private static function toRgba(string $color): string
    {
        return $color[2] . $color[1] . $color[0] . $color[3];
    }
}
