<?php

declare(strict_types=1);

namespace Phpromium\Graphics\Shaping;

use Phpromium\Graphics\BinaryReader;

final class LegacyKerning implements Kerning
{
    private const HORIZONTAL_PAIRS = 0x0001;
    private const COVERAGE_MASK = 0xff07;
    private const HEADER_SIZE = 14;
    private const PAIR_SIZE = 6;

    /** @var ?array<int,int> */
    private ?array $pairs = null;

    public function __construct(private readonly string $table) {}

    public function between(int $left, int $right): float
    {
        $this->pairs ??= $this->readPairs();

        return (float) ($this->pairs[$left << 16 | $right] ?? 0);
    }

    /** @return array<int,int> */
    private function readPairs(): array
    {
        $reader = new BinaryReader($this->table);
        $pairs = [];
        $start = 4;
        for ($left = $reader->uint16At(0) === 0 ? $reader->uint16At(2) : 0; $left > 0; $left--) {
            if (($reader->uint16At($start + 4) & self::COVERAGE_MASK) === self::HORIZONTAL_PAIRS) {
                for ($index = 0, $count = $reader->uint16At($start + 6); $index < $count; $index++) {
                    $pair = $start + self::HEADER_SIZE + self::PAIR_SIZE * $index;
                    $key = $reader->uint32At($pair);
                    $pairs[$key] = ($pairs[$key] ?? 0) + $reader->int16At($pair + 4);
                }
            }
            $start += $reader->uint16At($start + 2);
        }

        return $pairs;
    }
}
