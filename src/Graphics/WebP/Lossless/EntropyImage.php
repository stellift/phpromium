<?php

declare(strict_types=1);

namespace Phpromium\Graphics\WebP\Lossless;

use RuntimeException;

final class EntropyImage
{
    private const LITERALS = 256;
    private const LENGTH_CODES = 24;
    private const DISTANCE_CODES = 40;
    private const CACHE_MULTIPLIER = 0x1e35a7bd;
    private const NEAR_CODES = 120;
    private const NEAR_OFFSETS = "\x18\x07\x17\x19\x28\x06\x27\x29\x16\x1a\x26\x2a\x38\x05\x37\x39\x15\x1b\x36\x3a\x25\x2b\x48\x04\x47\x49\x14\x1c\x35\x3b\x46\x4a\x24\x2c\x58\x45\x4b\x34\x3c\x03\x57\x59\x13\x1d\x56\x5a\x23\x2d\x44\x4c\x55\x5b\x33\x3d\x68\x02\x67\x69\x12\x1e\x66\x6a\x22\x2e\x54\x5c\x43\x4d\x65\x6b\x32\x3e\x78\x01\x77\x79\x53\x5d\x11\x1f\x64\x6c\x42\x4e\x76\x7a\x21\x2f\x75\x7b\x31\x3f\x63\x6d\x52\x5e\x00\x74\x7c\x41\x4f\x10\x20\x62\x6e\x30\x73\x7d\x51\x5f\x40\x72\x7e\x61\x6f\x50\x71\x7f\x60\x70";

    private readonly PrefixCodeReader $codes;
    private int $cacheBits = 0;
    private int $groupBits = 0;
    /** @var ?list<int> */
    private ?array $groupMap = null;

    public function __construct(private readonly BitReader $reader)
    {
        $this->codes = new PrefixCodeReader($reader);
    }

    /** @return list<int> */
    public function decode(int $width, int $height, bool $isMain): array
    {
        $this->cacheBits = $this->reader->read(1) === 1 ? $this->reader->read(4) : 0;
        $groupCount = 1;
        if ($isMain && $this->reader->read(1) === 1) {
            $this->groupBits = $this->reader->read(3) + 2;
            $blocks = (new self($this->reader))->decode(self::blockCount($width, $this->groupBits), self::blockCount($height, $this->groupBits), false);
            $this->groupMap = array_map(static fn(int $color) => $color >> 8 & 0xffff, $blocks);
            $groupCount = max($this->groupMap) + 1;
        }
        $groups = [];
        for ($index = 0; $index < $groupCount; $index++) {
            $groups[] = $this->readGroup();
        }

        return $this->readPixels($groups, $width, $width * $height);
    }

    public static function blockCount(int $size, int $bits): int
    {
        return $size + (1 << $bits) - 1 >> $bits;
    }

    /** @return array{PrefixCode,PrefixCode,PrefixCode,PrefixCode,PrefixCode} */
    private function readGroup(): array
    {
        $cacheSize = $this->cacheBits === 0 ? 0 : 1 << $this->cacheBits;

        return [
            $this->codes->read(self::LITERALS + self::LENGTH_CODES + $cacheSize),
            $this->codes->read(self::LITERALS),
            $this->codes->read(self::LITERALS),
            $this->codes->read(self::LITERALS),
            $this->codes->read(self::DISTANCE_CODES),
        ];
    }

    /**
     * @param list<array{PrefixCode,PrefixCode,PrefixCode,PrefixCode,PrefixCode}> $groups
     * @return list<int>
     */
    private function readPixels(array $groups, int $width, int $total): array
    {
        $reader = $this->reader;
        $groupMap = $this->groupMap;
        $groupBits = $this->groupBits;
        $groupMask = $groupMap === null ? -1 : (1 << $groupBits) - 1;
        $groupsPerLine = self::blockCount($width, $groupBits);
        $cacheShift = 32 - $this->cacheBits;
        $usesCache = $this->cacheBits > 0;
        $cache = $usesCache ? array_fill(0, 1 << $this->cacheBits, 0) : [];
        $cachedUntil = 0;
        $pixels = [];
        $position = $column = $row = 0;
        [$greenCode, $redCode, $blueCode, $alphaCode, $distanceCode] = $groups[0];
        while ($position < $total) {
            if ($groupMap !== null) {
                [$greenCode, $redCode, $blueCode, $alphaCode, $distanceCode] = $groups[$groupMap[($row >> $groupBits) * $groupsPerLine + ($column >> $groupBits)]];
            }
            do {
                $symbol = $reader->decode($greenCode);
                if ($symbol < self::LITERALS) {
                    $red = $reader->decode($redCode);
                    $blue = $reader->decode($blueCode);
                    $pixels[] = $reader->decode($alphaCode) << 24 | $red << 16 | $symbol << 8 | $blue;
                } elseif ($symbol < self::LITERALS + self::LENGTH_CODES) {
                    $length = min($this->readPrefixed($symbol - self::LITERALS), $total - $position);
                    $distance = self::toLinearDistance($this->readPrefixed($reader->decode($distanceCode)), $width);
                    if ($distance > $position || $reader->isExhausted()) {
                        throw new RuntimeException('Corrupt WebP');
                    }
                    for ($source = $position - $distance, $end = $source + $length; $source < $end; $source++) {
                        $pixels[] = $pixels[$source];
                    }
                    $position += $length;
                    $column += $length;
                    $row += intdiv($column, $width);
                    $column %= $width;
                    break;
                } else {
                    for (; $cachedUntil < $position; $cachedUntil++) {
                        $cache[($pixels[$cachedUntil] * self::CACHE_MULTIPLIER & 0xffffffff) >> $cacheShift] = $pixels[$cachedUntil];
                    }
                    $pixels[] = $cache[$symbol - self::LITERALS - self::LENGTH_CODES] ?? 0;
                }
                $position++;
                if (++$column === $width) {
                    $column = 0;
                    $row++;
                    break;
                }
            } while (($column & $groupMask) !== 0);
            if ($reader->isExhausted()) {
                throw new RuntimeException('Corrupt WebP');
            }
        }

        return $pixels;
    }

    private function readPrefixed(int $code): int
    {
        if ($code < 4) {
            return $code + 1;
        }
        $extraBits = $code - 2 >> 1;

        return (2 + ($code & 1) << $extraBits) + $this->reader->read($extraBits) + 1;
    }

    private static function toLinearDistance(int $code, int $width): int
    {
        if ($code > self::NEAR_CODES) {
            return $code - self::NEAR_CODES;
        }
        $packed = ord(self::NEAR_OFFSETS[$code - 1]);

        return max(1, ($packed >> 4) * $width + 8 - ($packed & 15));
    }
}
