<?php

declare(strict_types=1);

namespace Phpromium\Shell;

use Phpromium\Graphics\PackedPixels;

final class Corners
{
    private const SAMPLES = 4;
    private const OPAQUE = 255;

    /** @var array<int,list<array{int,list<int>}>> */
    private static array $profiles = [];

    /**
     * @param list<string> $rows
     * @param list<string> $behind
     * @param int $first the position of the first row in a picture of the given height, when only a part is rounded
     * @return list<string>
     */
    public static function round(array $rows, array $behind, int $left, int $top, int $radius, int $first = 0, ?int $height = null): array
    {
        $height ??= count($rows);
        $width = intdiv(strlen($rows[0] ?? ''), 4);
        if ($width < 2 * $radius || $height < 2 * $radius) {
            return $rows;
        }
        foreach (self::profile($radius) as $distance => [$outside, $edge]) {
            foreach ([$distance, $height - 1 - $distance] as $y) {
                if (isset($rows[$y - $first])) {
                    $rows[$y - $first] = self::roundRow($rows[$y - $first], $behind[$top + $y], $left, $width, $outside, $edge);
                }
            }
        }

        return $rows;
    }

    /** @param list<int> $edge */
    private static function roundRow(string $row, string $under, int $left, int $width, int $outside, array $edge): string
    {
        $count = $outside + count($edge);
        $weights = [...array_fill(0, $outside, 0), ...$edge];
        foreach ([[0, $weights], [$width - $count, array_reverse($weights)]] as [$start, $side]) {
            $mask = '';
            foreach ($side as $weight) {
                $mask .= pack('V', $weight);
            }
            $mixed = PackedPixels::mixByWeights(substr($under, ($left + $start) * 4, $count * 4), substr($row, $start * 4, $count * 4), $mask);
            $row = substr_replace($row, $mixed, $start * 4, $count * 4);
        }

        return $row;
    }

    /** @return list<array{int,list<int>}> */
    private static function profile(int $radius): array
    {
        return self::$profiles[$radius] ??= array_map(static fn(int $y) => self::profileRow($radius, $y), range(0, $radius - 1));
    }

    /** @return array{int,list<int>} */
    private static function profileRow(int $radius, int $y): array
    {
        $outside = 0;
        $edge = [];
        for ($x = 0; $x < $radius; $x++) {
            $covered = 0;
            for ($sample = 0; $sample < self::SAMPLES ** 2; $sample++) {
                $dx = $radius - $x - ($sample % self::SAMPLES + 0.5) / self::SAMPLES;
                $dy = $radius - $y - (intdiv($sample, self::SAMPLES) + 0.5) / self::SAMPLES;
                $covered += $dx * $dx + $dy * $dy <= $radius * $radius ? 1 : 0;
            }
            if ($covered === self::SAMPLES ** 2) {
                break;
            }
            if ($covered === 0) {
                $outside++;
            } else {
                $edge[] = intdiv($covered * self::OPAQUE, self::SAMPLES ** 2);
            }
        }

        return [$outside, $edge];
    }
}
