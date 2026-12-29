<?php

declare(strict_types=1);

namespace Phpromium\Graphics;

use Phpromium\Graphics\Variation\GlyphVariations;

final class GlyphOutlines implements OutlineSource
{
    private const MAX_COMPONENT_DEPTH = 5;
    private const HEADER_SIZE = 10;

    private const POINT_ON_CURVE = 1;
    private const POINT_SHORT_X = 2;
    private const POINT_SHORT_Y = 4;
    private const POINT_REPEAT = 8;
    private const POINT_SAME_X = 16;
    private const POINT_SAME_Y = 32;


    private readonly BinaryReader $locations;
    private ?GlyphVariations $variations = null;

    public function __construct(
        private readonly string $glyphData,
        string $locationData,
        private readonly int $glyphCount,
        private readonly bool $hasLongOffsets,
    ) {
        $this->locations = new BinaryReader($locationData);
    }

    public function varied(GlyphVariations $variations): static
    {
        $varied = clone $this;
        $varied->variations = $variations;

        return $varied;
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

        if ($contourCount < 0) {
            return CompositeGlyph::assemble($reader, $glyph, fn(int $component) => $this->contours($component, $depth + 1), $this->variations);
        }
        $contours = self::readSimpleGlyph($reader, $contourCount);

        return $this->variations?->adjust($glyph, $contours) ?? $contours;
    }

    private function dataOffset(int $glyph): int
    {
        return $this->hasLongOffsets ? $this->locations->uint32At(4 * $glyph) : 2 * $this->locations->uint16At(2 * $glyph);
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
