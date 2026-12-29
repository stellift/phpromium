<?php

declare(strict_types=1);

namespace Phpromium\Paint;

final class BlurredCoverage
{
    private const PASSES = 3;

    /**
     * @param list<string> $rows
     * @return list<list<int>>
     */
    public static function fromBlackOnWhite(array $rows, int $width, float $deviation): array
    {
        $coverage = [];
        foreach ($rows as $row) {
            $line = [];
            for ($offset = 0, $end = $width * 4; $offset < $end; $offset += 4) {
                $line[] = 256 - ord($row[$offset]) - (ord($row[$offset]) >> 7);
            }
            $coverage[] = $line;
        }
        $radius = max(1, (int) round(sqrt(4 * $deviation * $deviation + 1) / 2 - 0.5));
        for ($pass = 0; $pass < self::PASSES; $pass++) {
            $coverage = array_map(static fn(array $line) => self::averageLine($line, $radius), $coverage);
        }
        $coverage = self::transpose($coverage);
        for ($pass = 0; $pass < self::PASSES; $pass++) {
            $coverage = array_map(static fn(array $line) => self::averageLine($line, $radius), $coverage);
        }

        return array_map(static fn(array $line) => array_map(static fn(int|float $value) => (int) round($value), $line), self::transpose($coverage));
    }

    /**
     * @param list<int|float> $line
     * @return list<float>
     */
    private static function averageLine(array $line, int $radius): array
    {
        $size = 2 * $radius + 1;
        $sum = 0;
        for ($index = 0; $index < $radius; $index++) {
            $sum += $line[$index] ?? 0;
        }
        $averaged = [];
        foreach ($line as $index => $value) {
            $sum += ($line[$index + $radius] ?? 0) - ($line[$index - $radius - 1] ?? 0);
            $averaged[] = $sum / $size;
        }

        return $averaged;
    }

    /**
     * @param list<list<int|float>> $lines
     * @return list<list<int|float>>
     */
    private static function transpose(array $lines): array
    {
        return count($lines) === 1 ? array_map(static fn(int|float $value) => [$value], $lines[0]) : array_map(null, ...$lines);
    }
}
