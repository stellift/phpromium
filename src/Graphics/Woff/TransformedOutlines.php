<?php

declare(strict_types=1);

namespace Phpromium\Graphics\Woff;

use Phpromium\Graphics\BinaryReader;
use Phpromium\Graphics\CompositeGlyph;
use Phpromium\Graphics\OutlineSource;
use Phpromium\Graphics\Variation\GlyphVariations;

final class TransformedOutlines implements OutlineSource
{
    private const HEADER_SIZE = 36;
    private const COMPOSITE = 0xffff;
    private const MAX_COMPONENT_DEPTH = 5;
    private const MORE_COMPONENTS = 32;

    private ?GlyphVariations $variations = null;
    private readonly string $flags;
    private readonly string $points;
    private readonly string $composites;
    /** @var array<int,array{list<int>,int,int}> contour sizes, first flag and first point byte by glyph */
    private array $simpleGlyphs = [];
    /** @var array<int,int> composite data offset by glyph */
    private array $compositeGlyphs = [];

    public function __construct(string $table)
    {
        $header = unpack('nreserved/noptions/nglyphs/nformat/Ncontours/Npoints/Nflags/Npositions/Ncomposites/Nboxes/Ninstructions', $table);
        $offset = self::HEADER_SIZE;
        $contourCounts = array_values(unpack('n*', substr($table, $offset, $header['contours'])) ?: []);
        $offset += $header['contours'];
        $sizes = new BinaryReader(substr($table, $offset, $header['points']));
        $offset += $header['points'];
        $this->flags = substr($table, $offset, $header['flags']);
        $offset += $header['flags'];
        $this->points = substr($table, $offset, $header['positions']);
        $offset += $header['positions'];
        $this->composites = substr($table, $offset, $header['composites']);
        $this->locateGlyphs($contourCounts, $sizes);
    }

    /** @param list<int> $contourCounts */
    private function locateGlyphs(array $contourCounts, BinaryReader $sizes): void
    {
        $flag = 0;
        $points = new BinaryReader($this->points);
        $composites = new BinaryReader($this->composites);
        foreach ($contourCounts as $glyph => $contourCount) {
            if ($contourCount === self::COMPOSITE) {
                $this->compositeGlyphs[$glyph] = $composites->offset();
                if (self::skipComponents($composites)) {
                    self::readShort($points);
                }
            } elseif ($contourCount > 0) {
                $contourSizes = [];
                for ($contour = 0; $contour < $contourCount; $contour++) {
                    $contourSizes[] = self::readShort($sizes);
                }
                $this->simpleGlyphs[$glyph] = [$contourSizes, $flag, $points->offset()];
                for ($end = $flag + array_sum($contourSizes); $flag < $end; $flag++) {
                    $points->skip(self::byteCount(ord($this->flags[$flag] ?? "\0") & 0x7f));
                }
                self::readShort($points);
            }
        }
    }

    private static function skipComponents(BinaryReader $reader): bool
    {
        $hasInstructions = false;
        do {
            $flags = $reader->uint16();
            $reader->skip(2 + ($flags & 1 ? 4 : 2) + match (true) {
                ($flags & 8) !== 0 => 2,
                ($flags & 64) !== 0 => 4,
                ($flags & 128) !== 0 => 8,
                default => 0,
            });
            $hasInstructions = $hasInstructions || ($flags & 256) !== 0;
        } while ($flags & self::MORE_COMPONENTS);

        return $hasInstructions;
    }

    private static function readShort(BinaryReader $reader): int
    {
        $code = $reader->uint8();

        return match ($code) {
            253 => $reader->uint16(),
            254 => $reader->uint8() + 506,
            255 => $reader->uint8() + 253,
            default => $code,
        };
    }

    private static function byteCount(int $flag): int
    {
        return match (true) {
            $flag < 84 => 1,
            $flag < 120 => 2,
            $flag < 124 => 3,
            default => 4,
        };
    }

    public function varied(GlyphVariations $variations): static
    {
        $varied = clone $this;
        $varied->variations = $variations;

        return $varied;
    }

    public function contours(int $glyph, int $depth = 0): array
    {
        if (isset($this->compositeGlyphs[$glyph]) && $depth <= self::MAX_COMPONENT_DEPTH) {
            $reader = new BinaryReader($this->composites, $this->compositeGlyphs[$glyph]);
            return CompositeGlyph::assemble($reader, $glyph, fn(int $component) => $this->contours($component, $depth + 1), $this->variations);
        }

        $contours = isset($this->simpleGlyphs[$glyph]) ? $this->readSimple(...$this->simpleGlyphs[$glyph]) : [];

        return $this->variations?->adjust($glyph, $contours) ?? $contours;
    }

    /**
     * @param list<int> $contourSizes
     * @return list<list<array{int,int,bool}>>
     */
    private function readSimple(array $contourSizes, int $flagOffset, int $pointOffset): array
    {
        $reader = new BinaryReader($this->points, $pointOffset);
        $x = $y = 0;
        $contours = [];
        foreach ($contourSizes as $size) {
            $contour = [];
            for ($point = 0; $point < $size; $point++) {
                $flag = ord($this->flags[$flagOffset++] ?? "\0");
                [$dx, $dy] = self::readDelta($reader, $flag & 0x7f);
                $x += $dx;
                $y += $dy;
                $contour[] = [$x, $y, $flag < 0x80];
            }
            $contours[] = $contour;
        }

        return $contours;
    }

    /** @return array{int,int} */
    private static function readDelta(BinaryReader $reader, int $flag): array
    {
        $first = $reader->uint8();
        if ($flag < 10) {
            return [0, self::signed($flag, (($flag & 14) << 7) + $first)];
        }
        if ($flag < 20) {
            return [self::signed($flag, (($flag - 10 & 14) << 7) + $first), 0];
        }
        if ($flag < 84) {
            $base = $flag - 20;
            return [self::signed($flag, 1 + ($base & 0x30) + ($first >> 4)), self::signed($flag >> 1, 1 + (($base & 0x0c) << 2) + ($first & 0x0f))];
        }
        $second = $reader->uint8();
        if ($flag < 120) {
            $base = $flag - 84;
            return [self::signed($flag, 1 + (intdiv($base, 12) << 8) + $first), self::signed($flag >> 1, 1 + ((($base % 12) >> 2) << 8) + $second)];
        }
        $third = $reader->uint8();
        if ($flag < 124) {
            return [self::signed($flag, ($first << 4) + ($second >> 4)), self::signed($flag >> 1, (($second & 0x0f) << 8) + $third)];
        }

        return [self::signed($flag, ($first << 8) + $second), self::signed($flag >> 1, ($third << 8) + $reader->uint8())];
    }

    private static function signed(int $flag, int $magnitude): int
    {
        return $flag & 1 ? $magnitude : -$magnitude;
    }
}
