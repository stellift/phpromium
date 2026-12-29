<?php

declare(strict_types=1);

namespace Phpromium\Graphics\Variation;

use Phpromium\Graphics\BinaryReader;

final class PackedNumbers
{
    private const LONG_COUNT = 0x80;
    private const POINT_WORDS = 0x80;
    private const DELTA_ZEROS = 0x80;
    private const DELTA_WORDS = 0x40;

    /** @return ?list<int> null means every point */
    public static function readPoints(BinaryReader $reader): ?array
    {
        $count = $reader->uint8();
        if ($count & self::LONG_COUNT) {
            $count = ($count & self::LONG_COUNT - 1) << 8 | $reader->uint8();
        }
        if ($count === 0) {
            return null;
        }
        $points = [];
        $point = 0;
        while (count($points) < $count) {
            $control = $reader->uint8();
            for ($left = ($control & self::POINT_WORDS - 1) + 1; $left > 0 && count($points) < $count; $left--) {
                $point += $control & self::POINT_WORDS ? $reader->uint16() : $reader->uint8();
                $points[] = $point;
            }
        }

        return $points;
    }

    /** @return list<int> */
    public static function readDeltas(BinaryReader $reader, int $count): array
    {
        $deltas = [];
        while (count($deltas) < $count) {
            $control = $reader->uint8();
            for ($left = ($control & self::DELTA_WORDS - 1) + 1; $left > 0 && count($deltas) < $count; $left--) {
                $deltas[] = match (true) {
                    ($control & self::DELTA_ZEROS) !== 0 => 0,
                    ($control & self::DELTA_WORDS) !== 0 => $reader->int16(),
                    default => $reader->int8(),
                };
            }
        }

        return $deltas;
    }
}
