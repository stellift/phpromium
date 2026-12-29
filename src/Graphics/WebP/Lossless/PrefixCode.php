<?php

declare(strict_types=1);

namespace Phpromium\Graphics\WebP\Lossless;

use RuntimeException;

final class PrefixCode
{
    public const MAX_LENGTH = 15;
    public const LOOKUP_MASK = (1 << self::LOOKUP_BITS) - 1;
    private const LOOKUP_BITS = 9;
    private const NOT_FOUND = -1;

    /** @var list<int> */
    public readonly array $lookup;
    /** @var array<int,int> */
    private readonly array $longCodes;

    /** @param array<int,int> $lengths */
    public function __construct(array $lengths)
    {
        $lengths = array_filter($lengths);
        if (count($lengths) < 2) {
            $this->lookup = array_fill(0, 1 << self::LOOKUP_BITS, (array_key_first($lengths) ?? 0) << 4);
            $this->longCodes = [];

            return;
        }
        $lookup = array_fill(0, 1 << self::LOOKUP_BITS, self::NOT_FOUND);
        $longCodes = [];
        foreach (self::assignCodes($lengths) as $symbol => $code) {
            $length = $lengths[$symbol];
            $entry = $symbol << 4 | $length;
            $reversed = self::reverse($code, $length);
            if ($length > self::LOOKUP_BITS) {
                $longCodes[1 << $length | $reversed] = $entry;
                continue;
            }
            for ($slot = $reversed; $slot <= self::LOOKUP_MASK; $slot += 1 << $length) {
                $lookup[$slot] = $entry;
            }
        }
        $this->lookup = $lookup;
        $this->longCodes = $longCodes;
    }

    /**
     * @param array<int,int> $lengths
     * @return array<int,int>
     */
    private static function assignCodes(array $lengths): array
    {
        $counts = array_count_values($lengths);
        $code = 0;
        $next = [];
        for ($length = 1; $length <= self::MAX_LENGTH; $length++) {
            $code = $code + ($counts[$length - 1] ?? 0) << 1;
            $next[$length] = $code;
        }
        $codes = [];
        foreach ($lengths as $symbol => $length) {
            $codes[$symbol] = $next[$length]++;
        }

        return $codes;
    }

    private static function reverse(int $code, int $length): int
    {
        $reversed = 0;
        for ($bit = 0; $bit < $length; $bit++) {
            $reversed = $reversed << 1 | $code >> $bit & 1;
        }

        return $reversed;
    }

    public function findLong(int $bits): int
    {
        for ($length = self::LOOKUP_BITS + 1; $length <= self::MAX_LENGTH; $length++) {
            $entry = $this->longCodes[1 << $length | $bits & (1 << $length) - 1] ?? null;
            if ($entry !== null) {
                return $entry;
            }
        }
        throw new RuntimeException('Corrupt WebP');
    }
}
