<?php

declare(strict_types=1);

namespace Phpromium\Compression;

use RuntimeException;

final class PrefixCode
{
    public const ROOT_BITS = 9;
    private const MAX_LENGTH = 15;
    private const LENGTH_ORDER = [1, 2, 3, 4, 0, 5, 17, 6, 16, 7, 8, 9, 10, 11, 12, 13, 14, 15];
    private const REPEAT_PREVIOUS = 16;

    /** @var list<int> */
    public readonly array $root;
    public readonly int $rootMask;
    /** @var array<int,int> */
    public readonly array $long;

    /** @param array<int,int> $lengths code length by symbol */
    private function __construct(array $lengths)
    {
        $byLength = [];
        foreach ($lengths as $symbol => $length) {
            $byLength[$length][] = $symbol;
        }
        ksort($byLength);
        $longest = array_key_last($byLength) ?? 0;
        $rootBits = min($longest, self::ROOT_BITS);
        $root = array_fill(0, 1 << $rootBits, -1);
        $long = [];
        $code = 0;
        $previousLength = 0;
        foreach ($byLength as $length => $symbols) {
            $code <<= $length - $previousLength;
            $previousLength = $length;
            sort($symbols);
            foreach ($symbols as $symbol) {
                $reversed = $length === 0 ? 0 : bindec(strrev(str_pad(decbin($code), $length, '0', STR_PAD_LEFT)));
                $code++;
                if ($length > $rootBits) {
                    $long[$length << 16 | $reversed] = $length << 16 | $symbol;
                    continue;
                }
                for ($index = $reversed, $end = 1 << $rootBits; $index < $end; $index += 1 << $length) {
                    $root[$index] = $length << 16 | $symbol;
                }
            }
        }
        $this->root = $root;
        $this->rootMask = (1 << $rootBits) - 1;
        $this->long = $long;
    }

    public static function read(BitStream $bits, int $alphabetSize): self
    {
        $skipped = $bits->read(2);

        return $skipped === 1 ? self::readSimple($bits, $alphabetSize) : self::readComplex($bits, $alphabetSize, $skipped);
    }

    private static function readSimple(BitStream $bits, int $alphabetSize): self
    {
        $count = $bits->read(2) + 1;
        $width = strlen(decbin($alphabetSize - 1));
        $symbols = [];
        for ($index = 0; $index < $count; $index++) {
            $symbols[] = $bits->read($width);
        }
        $lengths = match ($count) {
            1 => [0],
            2 => [1, 1],
            3 => [1, 2, 2],
            4 => $bits->read(1) === 0 ? [2, 2, 2, 2] : [1, 2, 3, 3],
        };

        return new self(array_combine($symbols, $lengths));
    }

    private static function readComplex(BitStream $bits, int $alphabetSize, int $skipped): self
    {
        $codeLengths = [];
        $space = 32;
        for ($index = $skipped; $index < count(self::LENGTH_ORDER) && $space > 0; $index++) {
            $length = self::readCodeLength($bits);
            if ($length > 0) {
                $codeLengths[self::LENGTH_ORDER[$index]] = $length;
                $space -= 32 >> $length;
            }
        }
        if (count($codeLengths) === 1) {
            $codeLengths = [array_key_first($codeLengths) => 0];
        }

        return new self(self::readLengths($bits, new self($codeLengths), $alphabetSize));
    }

    private static function readCodeLength(BitStream $bits): int
    {
        static $code = null;
        $code ??= new self([0 => 2, 3 => 2, 4 => 2, 2 => 3, 1 => 4, 5 => 4]);

        return $bits->decode($code);
    }

    /** @return array<int,int> */
    private static function readLengths(BitStream $bits, self $code, int $alphabetSize): array
    {
        $lengths = [];
        $space = 1 << self::MAX_LENGTH;
        $symbol = $repeat = $repeatedLength = 0;
        $previous = 8;
        while ($symbol < $alphabetSize && $space > 0) {
            $length = $bits->decode($code);
            if ($length < self::REPEAT_PREVIOUS) {
                $repeat = 0;
                if ($length > 0) {
                    $lengths[$symbol] = $previous = $length;
                    $space -= 1 << self::MAX_LENGTH - $length;
                }
                $symbol++;
                continue;
            }
            $extraBits = $length - 14;
            $newLength = $length === self::REPEAT_PREVIOUS ? $previous : 0;
            if ($newLength !== $repeatedLength) {
                $repeat = 0;
                $repeatedLength = $newLength;
            }
            $before = $repeat;
            $repeat = ($repeat > 0 ? $repeat - 2 << $extraBits : 0) + $bits->read($extraBits) + 3;
            $added = $repeat - $before;
            if ($symbol + $added > $alphabetSize) {
                throw new RuntimeException('Invalid brotli prefix code');
            }
            if ($newLength > 0) {
                for ($index = 0; $index < $added; $index++) {
                    $lengths[$symbol + $index] = $newLength;
                }
                $space -= $added << self::MAX_LENGTH - $newLength;
            }
            $symbol += $added;
        }

        return $lengths;
    }
}
