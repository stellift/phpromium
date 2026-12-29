<?php

declare(strict_types=1);

namespace Phpromium\Graphics\Variation;

use Phpromium\Graphics\BinaryReader;

final class GlyphVariations
{
    private const PHANTOM_POINTS = 4;
    private const NORMALIZED_ONE = 16384;
    private const LONG_OFFSETS = 1;
    private const SHARED_POINTS = 0x8000;
    private const TUPLE_COUNT = 0x0fff;
    private const EMBEDDED_PEAK = 0x8000;
    private const INTERMEDIATE_REGION = 0x4000;
    private const PRIVATE_POINTS = 0x2000;
    private const TUPLE_INDEX = 0x0fff;

    private readonly BinaryReader $reader;
    private readonly int $axisCount;

    /** @param list<float> $coordinates */
    public function __construct(private readonly string $table, private readonly array $coordinates)
    {
        $this->reader = new BinaryReader($table);
        $this->axisCount = $this->reader->uint16At(4);
    }

    /**
     * @param list<list<array{int|float,int|float,bool}>> $contours
     * @return list<list<array{int|float,int|float,bool}>>
     */
    public function adjust(int $glyph, array $contours): array
    {
        $deltas = $this->deltas($glyph, $contours, array_sum(array_map(count(...), $contours)));
        if ($deltas === null) {
            return $contours;
        }
        [$xs, $ys] = $deltas;
        $origin = $xs[count($xs) - self::PHANTOM_POINTS];
        $point = 0;
        foreach ($contours as &$contour) {
            foreach ($contour as &$position) {
                $position[0] += $xs[$point] - $origin;
                $position[1] += $ys[$point];
                $point++;
            }
            unset($position);
        }

        return $contours;
    }

    /** @return list<array{float,float}> */
    public function componentShifts(int $glyph, int $count): array
    {
        $deltas = $this->deltas($glyph, [], $count);

        return $deltas === null ? [] : array_map(null, ...$deltas);
    }

    /**
     * @param list<list<array{int|float,int|float,bool}>> $contours
     * @return ?array{list<float>,list<float>}
     */
    private function deltas(int $glyph, array $contours, int $pointCount): ?array
    {
        [$start, $end] = $this->locate($glyph);
        if ($end <= $start) {
            return null;
        }
        $pointCount += self::PHANTOM_POINTS;
        $tupleCount = $this->reader->uint16At($start);
        $headers = new BinaryReader($this->table, $start + 4);
        $data = $start + $this->reader->uint16At($start + 2);
        $sharedPoints = null;
        if ($tupleCount & self::SHARED_POINTS) {
            $shared = new BinaryReader($this->table, $data);
            $sharedPoints = PackedNumbers::readPoints($shared);
            $data = $shared->offset();
        }
        $xs = $ys = array_fill(0, $pointCount, 0.0);
        for ($left = $tupleCount & self::TUPLE_COUNT; $left > 0; $left--) {
            $size = $headers->uint16();
            $index = $headers->uint16();
            $scalar = $this->readScalar($headers, $index);
            if ($scalar !== 0.0) {
                $body = new BinaryReader($this->table, $data);
                $points = $index & self::PRIVATE_POINTS ? PackedNumbers::readPoints($body) : $sharedPoints;
                $count = $points === null ? $pointCount : count($points);
                $moves = PackedNumbers::readDeltas($body, 2 * $count);
                self::accumulate($xs, $points, array_slice($moves, 0, $count), $contours, 0, $scalar);
                self::accumulate($ys, $points, array_slice($moves, $count), $contours, 1, $scalar);
            }
            $data += $size;
        }

        return [$xs, $ys];
    }

    /** @return array{int,int} */
    private function locate(int $glyph): array
    {
        if ($glyph >= $this->reader->uint16At(12)) {
            return [0, 0];
        }
        $data = $this->reader->uint32At(16);

        return $this->reader->uint16At(14) & self::LONG_OFFSETS
            ? [$data + $this->reader->uint32At(20 + 4 * $glyph), $data + $this->reader->uint32At(24 + 4 * $glyph)]
            : [$data + 2 * $this->reader->uint16At(20 + 2 * $glyph), $data + 2 * $this->reader->uint16At(22 + 2 * $glyph)];
    }

    private function readScalar(BinaryReader $headers, int $index): float
    {
        $peaks = $index & self::EMBEDDED_PEAK
            ? $this->readTuple($headers)
            : $this->readTuple(new BinaryReader($this->table, $this->reader->uint32At(8) + 2 * $this->axisCount * ($index & self::TUPLE_INDEX)));
        $starts = $ends = null;
        if ($index & self::INTERMEDIATE_REGION) {
            $starts = $this->readTuple($headers);
            $ends = $this->readTuple($headers);
        }
        $scalar = 1.0;
        foreach ($peaks as $axis => $peak) {
            $scalar *= AxisInfluence::of($this->coordinates[$axis] ?? 0.0, $starts[$axis] ?? min(0.0, $peak), $peak, $ends[$axis] ?? max(0.0, $peak));
        }

        return $scalar;
    }

    /** @return list<float> */
    private function readTuple(BinaryReader $reader): array
    {
        $tuple = [];
        for ($axis = 0; $axis < $this->axisCount; $axis++) {
            $tuple[] = $reader->int16() / self::NORMALIZED_ONE;
        }

        return $tuple;
    }

    /**
     * @param list<float> $totals
     * @param ?list<int> $points
     * @param list<int> $moves
     * @param list<list<array{int|float,int|float,bool}>> $contours
     */
    private static function accumulate(array &$totals, ?array $points, array $moves, array $contours, int $axis, float $scalar): void
    {
        if ($points === null) {
            foreach ($moves as $point => $move) {
                $totals[$point] += $move * $scalar;
            }

            return;
        }
        $known = array_combine($points, $moves);
        $first = 0;
        foreach ($contours as $contour) {
            $known += UntouchedPoints::interpolate(array_column($contour, $axis), $known, $first);
            $first += count($contour);
        }
        foreach ($known as $point => $move) {
            if (isset($totals[$point])) {
                $totals[$point] += $move * $scalar;
            }
        }
    }
}
