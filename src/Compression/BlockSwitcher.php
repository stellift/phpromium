<?php

declare(strict_types=1);

namespace Phpromium\Compression;

final class BlockSwitcher
{
    private const COUNT_BASES = [1, 5, 9, 13, 17, 25, 33, 41, 49, 65, 81, 97, 113, 145, 177, 209, 241, 305, 369, 497, 753, 1265, 2289, 4337, 8433, 16625];
    private const COUNT_EXTRA_BITS = [2, 2, 2, 2, 3, 3, 3, 3, 4, 4, 4, 4, 5, 5, 5, 5, 6, 6, 7, 8, 9, 10, 11, 12, 13, 24];

    public readonly int $typeCount;
    public int $type = 0;
    public int $remaining = PHP_INT_MAX;
    private int $previousType = 1;
    private ?PrefixCode $types = null;
    private ?PrefixCode $counts = null;

    public function __construct(private readonly BitStream $bits)
    {
        $this->typeCount = self::readVariableCount($bits);
        if ($this->typeCount > 1) {
            $this->types = PrefixCode::read($bits, $this->typeCount + 2);
            $this->counts = PrefixCode::read($bits, count(self::COUNT_BASES));
            $this->remaining = $this->readCount();
        }
    }

    public static function readVariableCount(BitStream $bits): int
    {
        if ($bits->read(1) === 0) {
            return 1;
        }
        $extraBits = $bits->read(3);

        return 1 + (1 << $extraBits) + $bits->read($extraBits);
    }

    private function readCount(): int
    {
        $code = $this->bits->decode($this->counts);

        return self::COUNT_BASES[$code] + $this->bits->read(self::COUNT_EXTRA_BITS[$code]);
    }

    public function advance(): void
    {
        $code = $this->bits->decode($this->types);
        $type = match ($code) {
            0 => $this->previousType,
            1 => ($this->type + 1) % $this->typeCount,
            default => $code - 2,
        };
        $this->previousType = $this->type;
        $this->type = $type;
        $this->remaining = $this->readCount();
    }
}
