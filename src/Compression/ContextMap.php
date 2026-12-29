<?php

declare(strict_types=1);

namespace Phpromium\Compression;

final class ContextMap
{
    /** @param list<int> $trees */
    private function __construct(public readonly int $treeCount, public readonly array $trees) {}

    public static function read(BitStream $bits, int $size): self
    {
        $treeCount = BlockSwitcher::readVariableCount($bits);
        if ($treeCount === 1) {
            return new self(1, array_fill(0, $size, 0));
        }
        $longestRun = $bits->read(1) === 1 ? $bits->read(4) + 1 : 0;
        $code = PrefixCode::read($bits, $treeCount + $longestRun);
        $trees = [];
        while (count($trees) < $size) {
            $symbol = $bits->decode($code);
            if ($symbol === 0) {
                $trees[] = 0;
            } elseif ($symbol <= $longestRun) {
                array_push($trees, ...array_fill(0, (1 << $symbol) + $bits->read($symbol), 0));
            } else {
                $trees[] = $symbol - $longestRun;
            }
        }

        return new self($treeCount, $bits->read(1) === 1 ? self::moveToFront($trees) : $trees);
    }

    /**
     * @param list<int> $indices
     * @return list<int>
     */
    private static function moveToFront(array $indices): array
    {
        $order = range(0, 255);
        $values = [];
        foreach ($indices as $index) {
            $value = $order[$index];
            $values[] = $value;
            if ($index > 0) {
                array_splice($order, $index, 1);
                array_unshift($order, $value);
            }
        }

        return $values;
    }
}
