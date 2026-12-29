<?php

declare(strict_types=1);

namespace Phpromium\Graphics\Jpeg;

use RuntimeException;

final class HuffmanTable
{
    public const FAST_BITS = 10;
    private const MAX_BITS = 16;

    /** @var list<int> */
    public readonly array $fast;
    /** @var array<int,int> */
    private readonly array $symbolsByCode;

    /** @param list<int> $countsByLength */
    public function __construct(array $countsByLength, string $symbols)
    {
        $fast = array_fill(0, 1 << self::FAST_BITS, 0);
        $symbolsByCode = [];
        $code = $index = 0;
        foreach ($countsByLength as $lengthIndex => $count) {
            $length = $lengthIndex + 1;
            for ($end = $index + $count; $index < $end; $index++, $code++) {
                $entry = $length << 8 | ord($symbols[$index] ?? "\0");
                if ($length > self::FAST_BITS) {
                    $symbolsByCode[1 << $length | $code] = $entry;
                    continue;
                }
                $shift = self::FAST_BITS - $length;
                for ($slot = $code << $shift, $last = $slot + (1 << $shift); $slot < $last && $slot < 1 << self::FAST_BITS; $slot++) {
                    $fast[$slot] = $entry;
                }
            }
            $code <<= 1;
        }
        $this->fast = $fast;
        $this->symbolsByCode = $symbolsByCode;
    }

    public function findLong(int $bits): int
    {
        for ($length = self::FAST_BITS + 1; $length <= self::MAX_BITS; $length++) {
            $entry = $this->symbolsByCode[1 << $length | $bits >> (self::MAX_BITS - $length)] ?? null;
            if ($entry !== null) {
                return $entry;
            }
        }
        throw new RuntimeException('Corrupt JPEG');
    }
}
