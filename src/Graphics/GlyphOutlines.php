<?php

declare(strict_types=1);

namespace Phpromium\Graphics;

final class GlyphOutlines
{
    private const MAX_COMPONENT_DEPTH = 5;
    private const HEADER_SIZE = 10;
    private const FIXED_POINT_ONE = 16384;

    private const POINT_ON_CURVE = 1;
    private const POINT_SHORT_X = 2;
    private const POINT_SHORT_Y = 4;
    private const POINT_REPEAT = 8;
    private const POINT_SAME_X = 16;
    private const POINT_SAME_Y = 32;

    private const COMPONENT_WORD_ARGUMENTS = 1;
    private const COMPONENT_ARGUMENTS_ARE_OFFSETS = 2;
    private const COMPONENT_SCALE = 8;
    private const COMPONENT_MORE = 32;
    private const COMPONENT_SCALE_XY = 64;
    private const COMPONENT_MATRIX = 128;

    private readonly BinaryReader $locations;

    public function __construct(
        private readonly string $glyphData,
        string $locationData,
        private readonly int $glyphCount,
        private readonly bool $hasLongOffsets,
    ) {
        $this->locations = new BinaryReader($locationData);
    }

    /** @return list<list<array{int|float,int|float,bool}>> */
    public function contours(int $glyph, int $depth = 0): array
    {
        if ($glyph >= $this->glyphCount || $depth > self::MAX_COMPONENT_DEPTH) {
            return [];
        }
        $start = $this->dataOffset($glyph);
        if ($start >= $this->dataOffset($glyph + 1)) {
            return [];
        }
        $reader = new BinaryReader($this->glyphData, $start);
        $contourCount = $reader->int16At($start);
        $reader->skip(self::HEADER_SIZE);

        return $contourCount < 0 ? $this->readComponents($reader, $depth) : self::readSimpleGlyph($reader, $contourCount);
    }

    private function dataOffset(int $glyph): int
    {
        return $this->hasLongOffsets ? $this->locations->uint32At(4 * $glyph) : 2 * $this->locations->uint16At(2 * $glyph);
    }

    private function readComponents(BinaryReader $reader, int $depth): array
    {
        $contours = [];
        do {
            $flags = $reader->uint16();
            $glyph = $reader->uint16();
            [$offsetX, $offsetY] = self::readComponentOffset($reader, $flags);
            $matrix = self::readComponentMatrix($reader, $flags);
            foreach ($this->contours($glyph, $depth + 1) as $contour) {
                $contours[] = self::transform($contour, $matrix, $offsetX, $offsetY);
            }
        } while ($flags & self::COMPONENT_MORE);

        return $contours;
    }

    /** @return array{int,int} */
    private static function readComponentOffset(BinaryReader $reader, int $flags): array
    {
        $arguments = $flags & self::COMPONENT_WORD_ARGUMENTS
            ? [$reader->int16(), $reader->int16()]
            : [$reader->int8(), $reader->int8()];

        return $flags & self::COMPONENT_ARGUMENTS_ARE_OFFSETS ? $arguments : [0, 0];
    }

    /** @return array{int|float,int|float,int|float,int|float} */
    private static function readComponentMatrix(BinaryReader $reader, int $flags): array
    {
        $readScale = static fn(): int|float => $reader->int16() / self::FIXED_POINT_ONE;
        if ($flags & self::COMPONENT_SCALE) {
            $scale = $readScale();

            return [$scale, 0, 0, $scale];
        }
        if ($flags & self::COMPONENT_SCALE_XY) {
            return [$readScale(), 0, 0, $readScale()];
        }
        if ($flags & self::COMPONENT_MATRIX) {
            return [$readScale(), $readScale(), $readScale(), $readScale()];
        }

        return [1, 0, 0, 1];
    }

    private static function transform(array $contour, array $matrix, int $offsetX, int $offsetY): array
    {
        [$xx, $xy, $yx, $yy] = $matrix;

        return array_map(static fn(array $point) => [
            $point[0] * $xx + $point[1] * $yx + $offsetX,
            $point[0] * $xy + $point[1] * $yy + $offsetY,
            $point[2],
        ], $contour);
    }

    private static function readSimpleGlyph(BinaryReader $reader, int $contourCount): array
    {
        $lastPoints = [];
        for ($index = 0; $index < $contourCount; $index++) {
            $lastPoints[] = $reader->uint16();
        }
        $instructionLength = $reader->uint16();
        $reader->skip($instructionLength);
        $flags = self::readPointFlags($reader, $contourCount === 0 ? 0 : end($lastPoints) + 1);
        $xs = self::readCoordinates($reader, $flags, self::POINT_SHORT_X, self::POINT_SAME_X);
        $ys = self::readCoordinates($reader, $flags, self::POINT_SHORT_Y, self::POINT_SAME_Y);
        $contours = [];
        $point = 0;
        foreach ($lastPoints as $lastPoint) {
            $contour = [];
            for (; $point <= $lastPoint; $point++) {
                $contour[] = [$xs[$point], $ys[$point], (bool) ($flags[$point] & self::POINT_ON_CURVE)];
            }
            $contours[] = $contour;
        }

        return $contours;
    }

    /** @return list<int> */
    private static function readPointFlags(BinaryReader $reader, int $pointCount): array
    {
        $flags = [];
        while (count($flags) < $pointCount) {
            $flag = $reader->uint8();
            $repetitions = $flag & self::POINT_REPEAT ? $reader->uint8() : 0;
            for ($copy = 0; $copy <= $repetitions; $copy++) {
                $flags[] = $flag;
            }
        }

        return array_slice($flags, 0, $pointCount);
    }

    /**
     * @param list<int> $flags
     * @return list<int>
     */
    private static function readCoordinates(BinaryReader $reader, array $flags, int $shortFlag, int $sameFlag): array
    {
        $coordinates = [];
        $value = 0;
        foreach ($flags as $flag) {
            if ($flag & $shortFlag) {
                $delta = $reader->uint8();
                $value += $flag & $sameFlag ? $delta : -$delta;
            } elseif (!($flag & $sameFlag)) {
                $value += $reader->int16();
            }
            $coordinates[] = $value;
        }

        return $coordinates;
    }
}
