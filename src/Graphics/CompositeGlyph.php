<?php

declare(strict_types=1);

namespace Phpromium\Graphics;

use Closure;
use Phpromium\Graphics\Variation\GlyphVariations;

final class CompositeGlyph
{
    private const FIXED_POINT_ONE = 16384;
    private const COMPONENT_WORD_ARGUMENTS = 1;
    private const COMPONENT_ARGUMENTS_ARE_OFFSETS = 2;
    private const COMPONENT_SCALE = 8;
    private const COMPONENT_MORE = 32;
    private const COMPONENT_SCALE_XY = 64;
    private const COMPONENT_MATRIX = 128;

    /**
     * @param Closure(int): list<list<array{int|float,int|float,bool}>> $contoursOf
     * @return list<list<array{int|float,int|float,bool}>>
     */
    public static function assemble(BinaryReader $reader, int $glyph, Closure $contoursOf, ?GlyphVariations $variations): array
    {
        $components = [];
        do {
            $flags = $reader->uint16();
            $component = $reader->uint16();
            [$offsetX, $offsetY] = self::readComponentOffset($reader, $flags);
            $matrix = self::readComponentMatrix($reader, $flags);
            $components[] = [$component, $matrix, $offsetX, $offsetY];
        } while ($flags & self::COMPONENT_MORE);
        $shifts = $variations?->componentShifts($glyph, count($components)) ?? [];
        $contours = [];
        foreach ($components as $index => [$component, $matrix, $offsetX, $offsetY]) {
            [$shiftX, $shiftY] = $shifts[$index] ?? [0, 0];
            foreach ($contoursOf($component) as $contour) {
                $contours[] = self::transform($contour, $matrix, $offsetX + $shiftX, $offsetY + $shiftY);
            }
        }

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

    private static function transform(array $contour, array $matrix, int|float $offsetX, int|float $offsetY): array
    {
        [$xx, $xy, $yx, $yy] = $matrix;

        return array_map(static fn(array $point) => [
            $point[0] * $xx + $point[1] * $yx + $offsetX,
            $point[0] * $xy + $point[1] * $yy + $offsetY,
            $point[2],
        ], $contour);
    }
}
