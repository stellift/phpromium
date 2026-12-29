<?php

declare(strict_types=1);

namespace Phpromium\Graphics\Emoji;

use Closure;
use Phpromium\Graphics\AffineTransform;
use Phpromium\Graphics\GlyphFlattener;
use Phpromium\Graphics\GlyphRasterizer;

final class ColorGlyphPainter
{
    private const FULL_COVERAGE = 256;
    private const MAX_DEPTH = 32;

    /** @param Closure(int): list<list<array{int|float,int|float,bool}>> $contoursOf outline of a glyph */
    public function __construct(private readonly ColorTable $table, private readonly Closure $contoursOf) {}

    /** @param AffineTransform $toPixels from font units, y up, to pixels of the surface, y down */
    public function paint(int $glyph, AffineTransform $toPixels, int $width, int $height): ColorSurface
    {
        $surface = new ColorSurface($width, $height);
        $everything = array_fill(0, $width * $height, 1.0);
        $paint = $this->table->paintOf($glyph);
        if ($paint !== null) {
            $this->paintNode($surface, $paint, $toPixels, $everything, 0);
            return $surface;
        }
        foreach ($this->table->flatLayers($glyph) as [$layer, $color]) {
            $this->fill($surface, new SolidPaint($color), $toPixels, $this->mask($surface, $layer, $toPixels, $everything));
        }

        return $surface;
    }

    /** @param array<int,float> $mask */
    private function paintNode(ColorSurface $surface, int $paint, AffineTransform $toPixels, array $mask, int $depth): void
    {
        if ($depth > self::MAX_DEPTH || $mask === []) {
            return;
        }
        $table = $this->table;
        switch ($table->reader->uint8At($paint)) {
            case ColorTable::LAYERS:
                foreach ($table->layers($paint) as $layer) {
                    $this->paintNode($surface, $layer, $toPixels, $mask, $depth + 1);
                }
                break;
            case ColorTable::GLYPH:
                $mask = $this->mask($surface, $table->reader->uint16At($paint + 4), $toPixels, $mask);
                $this->paintNode($surface, $table->child($paint), $toPixels, $mask, $depth + 1);
                break;
            case ColorTable::COLOR_GLYPH:
                $child = $table->paintOf($table->reader->uint16At($paint + 1));
                if ($child !== null) {
                    $this->paintNode($surface, $child, $toPixels, $mask, $depth + 1);
                }
                break;
            case ColorTable::COMPOSITE:
                $everything = array_fill(0, $surface->width * $surface->height, 1.0);
                $backdrop = new ColorSurface($surface->width, $surface->height);
                $this->paintNode($backdrop, $table->child($paint, 5), $toPixels, $everything, $depth + 1);
                $source = new ColorSurface($surface->width, $surface->height);
                $this->paintNode($source, $table->child($paint), $toPixels, $everything, $depth + 1);
                $backdrop->composite($source, $table->reader->uint8At($paint + 4));
                $surface->draw($backdrop, $mask);
                break;
            default:
                $source = $table->source($paint);
                $transform = $source === null ? $table->transform($paint) : null;
                if ($source !== null) {
                    $this->fill($surface, $source, $toPixels, $mask);
                } elseif ($transform !== null) {
                    $this->paintNode($surface, $table->child($paint), $toPixels->after($transform), $mask, $depth + 1);
                }
        }
    }

    /**
     * @param array<int,float> $mask
     * @return array<int,float>
     */
    private function mask(ColorSurface $surface, int $glyph, AffineTransform $toPixels, array $mask): array
    {
        $contours = ($this->contoursOf)($glyph);
        foreach ($contours as $number => $contour) {
            foreach ($contour as $index => [$x, $y, $isOnCurve]) {
                [$x, $y] = $toPixels->apply($x, $y);
                $contours[$number][$index] = [$x, -$y, $isOnCurve];
            }
        }
        [$left, $top, $rows] = GlyphRasterizer::rasterize(GlyphFlattener::flatten($contours, 1.0, 1), 0.0);
        $covered = [];
        foreach ($rows as $row => $coverages) {
            $y = $top + $row;
            if ($y < 0 || $y >= $surface->height) {
                continue;
            }
            foreach ($coverages as $column => $coverage) {
                $x = $left + $column;
                $index = $y * $surface->width + $x;
                if ($x >= 0 && $x < $surface->width && isset($mask[$index])) {
                    $covered[$index] = $mask[$index] * $coverage / self::FULL_COVERAGE;
                }
            }
        }

        return $covered;
    }

    /** @param array<int,float> $mask */
    private function fill(ColorSurface $surface, PaintSource $source, AffineTransform $toPixels, array $mask): void
    {
        if ($source instanceof SolidPaint) {
            $color = $source->colorAt(0.0, 0.0);
            foreach ($mask as $index => $coverage) {
                $surface->add($index, $color, $coverage);
            }
            return;
        }
        $toFont = $toPixels->inverse();
        if ($toFont === null) {
            return;
        }
        foreach ($mask as $index => $coverage) {
            [$x, $y] = $toFont->apply($index % $surface->width + 0.5, intdiv($index, $surface->width) + 0.5);
            $surface->add($index, $source->colorAt($x, $y), $coverage);
        }
    }
}
