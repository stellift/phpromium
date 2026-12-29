<?php

declare(strict_types=1);

namespace Phpromium\Compression;

use RuntimeException;

final class BrotliDictionary
{
    private const SIZE_BITS = [0, 0, 0, 0, 10, 10, 11, 11, 10, 10, 10, 10, 10, 9, 9, 8, 7, 7, 8, 7, 7, 6, 6, 5, 5];
    private const OMIT_FIRST = 11;
    private const UPPERCASE_FIRST = 10;
    private const UPPERCASE_ALL = 11;
    private const TRANSFORMS = [
        ["", 0, ""],
        ["", 0, " "],
        [" ", 0, " "],
        ["", 12, ""],
        ["", 10, " "],
        ["", 0, " the "],
        [" ", 0, ""],
        ["s ", 0, " "],
        ["", 0, " of "],
        ["", 10, ""],
        ["", 0, " and "],
        ["", 13, ""],
        ["", 1, ""],
        [", ", 0, " "],
        ["", 0, ", "],
        [" ", 10, " "],
        ["", 0, " in "],
        ["", 0, " to "],
        ["e ", 0, " "],
        ["", 0, "\""],
        ["", 0, "."],
        ["", 0, "\">"],
        ["", 0, "\n"],
        ["", 3, ""],
        ["", 0, "]"],
        ["", 0, " for "],
        ["", 14, ""],
        ["", 2, ""],
        ["", 0, " a "],
        ["", 0, " that "],
        [" ", 10, ""],
        ["", 0, ". "],
        [".", 0, ""],
        [" ", 0, ", "],
        ["", 15, ""],
        ["", 0, " with "],
        ["", 0, "'"],
        ["", 0, " from "],
        ["", 0, " by "],
        ["", 16, ""],
        ["", 17, ""],
        [" the ", 0, ""],
        ["", 4, ""],
        ["", 0, ". The "],
        ["", 11, ""],
        ["", 0, " on "],
        ["", 0, " as "],
        ["", 0, " is "],
        ["", 7, ""],
        ["", 1, "ing "],
        ["", 0, "\n\t"],
        ["", 0, ":"],
        [" ", 0, ". "],
        ["", 0, "ed "],
        ["", 20, ""],
        ["", 18, ""],
        ["", 6, ""],
        ["", 0, "("],
        ["", 10, ", "],
        ["", 8, ""],
        ["", 0, " at "],
        ["", 0, "ly "],
        [" the ", 0, " of "],
        ["", 5, ""],
        ["", 9, ""],
        [" ", 10, ", "],
        ["", 10, "\""],
        [".", 0, "("],
        ["", 11, " "],
        ["", 10, "\">"],
        ["", 0, "=\""],
        [" ", 0, "."],
        [".com/", 0, ""],
        [" the ", 0, " of the "],
        ["", 10, "'"],
        ["", 0, ". This "],
        ["", 0, ","],
        [".", 0, " "],
        ["", 10, "("],
        ["", 10, "."],
        ["", 0, " not "],
        [" ", 0, "=\""],
        ["", 0, "er "],
        [" ", 11, " "],
        ["", 0, "al "],
        [" ", 11, ""],
        ["", 0, "='"],
        ["", 11, "\""],
        ["", 10, ". "],
        [" ", 0, "("],
        ["", 0, "ful "],
        [" ", 10, ". "],
        ["", 0, "ive "],
        ["", 0, "less "],
        ["", 11, "'"],
        ["", 0, "est "],
        [" ", 10, "."],
        ["", 11, "\">"],
        [" ", 0, "='"],
        ["", 10, ","],
        ["", 0, "ize "],
        ["", 11, "."],
        ["\xc2\xa0", 0, ""],
        [" ", 0, ","],
        ["", 10, "=\""],
        ["", 11, "=\""],
        ["", 0, "ous "],
        ["", 11, ", "],
        ["", 10, "='"],
        [" ", 10, ","],
        [" ", 11, "=\""],
        [" ", 11, ", "],
        ["", 11, ","],
        ["", 11, "("],
        ["", 11, ". "],
        [" ", 11, "."],
        ["", 11, "='"],
        [" ", 11, ". "],
        [" ", 10, "=\""],
        [" ", 11, "='"],
        [" ", 10, "='"],
    ];

    private static ?string $words = null;

    public static function word(int $length, int $identifier): string
    {
        $bits = self::SIZE_BITS[$length] ?? 0;
        $transform = $identifier >> $bits;
        if ($bits === 0 || !isset(self::TRANSFORMS[$transform])) {
            throw new RuntimeException('Invalid brotli dictionary reference');
        }
        self::$words ??= gzuncompress(file_get_contents(__DIR__ . '/brotli-dictionary.bin'));
        $offset = 0;
        for ($shorter = 4; $shorter < $length; $shorter++) {
            $offset += $shorter << self::SIZE_BITS[$shorter];
        }
        [$prefix, $type, $suffix] = self::TRANSFORMS[$transform];
        $word = substr(self::$words, $offset + ($identifier & (1 << $bits) - 1) * $length, $length);

        return $prefix . self::transform($word, $type) . $suffix;
    }

    private static function transform(string $word, int $type): string
    {
        return match (true) {
            $type === 0 => $word,
            $type < self::UPPERCASE_FIRST => substr($word, 0, max(0, strlen($word) - $type)),
            $type === self::UPPERCASE_FIRST => self::uppercase($word, true),
            $type === self::UPPERCASE_ALL => self::uppercase($word, false),
            default => substr($word, $type - self::OMIT_FIRST),
        };
    }

    private static function uppercase(string $word, bool $isFirstOnly): string
    {
        for ($offset = 0, $length = strlen($word); $offset < $length;) {
            $lead = ord($word[$offset]);
            if ($lead < 0xc0) {
                $word[$offset] = strtoupper($word[$offset]);
                $offset++;
            } elseif ($lead < 0xe0) {
                if (isset($word[$offset + 1])) {
                    $word[$offset + 1] = chr(ord($word[$offset + 1]) ^ 32);
                }
                $offset += 2;
            } else {
                if (isset($word[$offset + 2])) {
                    $word[$offset + 2] = chr(ord($word[$offset + 2]) ^ 5);
                }
                $offset += 3;
            }
            if ($isFirstOnly) {
                break;
            }
        }

        return $word;
    }
}
