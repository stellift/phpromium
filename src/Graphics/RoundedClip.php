<?php

declare(strict_types=1);

namespace Phpromium\Graphics;

final class RoundedClip
{
    private const MAX_CACHED_SHAPES = 300;
    private const BYTES_PER_PIXEL = 4;

    /** @var array<string,array<int,list<array{int,int,int}>>> */
    private static array $outsides = [];
    /** @var array<int,string> */
    private array $savedRows = [];
    /** @var array<int,list<array{int,int,int}>> */
    private readonly array $outside;

    public function __construct(private readonly Canvas $canvas, private readonly RoundedRectangle $shape)
    {
        $this->outside = self::outsideSpans($shape);
        $clip = $canvas->clip;
        $top = (int) $shape->top;
        foreach ($this->outside as $row => $spans) {
            $y = $top + $row;
            if ($y >= $clip->top && $y < $clip->bottom) {
                $this->savedRows[$row] = $canvas->rows[$y];
            }
        }
    }

    public function restoreOutside(): void
    {
        $left = (int) $this->shape->left;
        $top = (int) $this->shape->top;
        foreach ($this->savedRows as $row => $saved) {
            $painted = $this->canvas->rows[$top + $row];
            if ($painted === $saved) {
                continue;
            }
            foreach ($this->outside[$row] as [$start, $end, $coverage]) {
                $start = max(0, $start + $left);
                $length = min($this->canvas->width, $end + $left) - $start;
                if ($length > 0) {
                    $painted = self::restore($painted, $saved, $start * self::BYTES_PER_PIXEL, $length * self::BYTES_PER_PIXEL, $coverage);
                }
            }
            $this->canvas->rows[$top + $row] = $painted;
        }
    }

    private static function restore(string $painted, string $saved, int $offset, int $length, int $coverage): string
    {
        if ($coverage < PathRasterizer::FULL_COVERAGE && $length <= 2 * self::BYTES_PER_PIXEL) {
            for ($end = $offset + $length; $offset < $end; $offset++) {
                $value = ord($painted[$offset]);
                $painted[$offset] = chr($value + ((ord($saved[$offset]) - $value) * $coverage + 128 >> 8));
            }

            return $painted;
        }
        $original = substr($saved, $offset, $length);
        $pixels = $coverage >= PathRasterizer::FULL_COVERAGE
            ? $original
            : PackedPixels::mix(substr($painted, $offset, $length), $original, $coverage >> 1);

        return substr_replace($painted, $pixels, $offset, $length);
    }

    /** @return array<int,list<array{int,int,int}>> */
    private static function outsideSpans(RoundedRectangle $shape): array
    {
        $key = $shape->shapeKey();
        if (isset(self::$outsides[$key])) {
            return self::$outsides[$key];
        }
        if (count(self::$outsides) >= self::MAX_CACHED_SHAPES) {
            self::$outsides = [];
        }
        $local = new RoundedRectangle(0, 0, $shape->width(), $shape->height(), $shape->radii);
        $width = (int) $shape->width();
        $height = (int) $shape->height();
        $contours = [[[0.0, 0.0], [(float) $width, 0.0], [(float) $width, (float) $height], [0.0, (float) $height]], $local->contour()];
        $topBand = min($height, (int) ceil($shape->topBand()));
        $bottomBand = max($topBand, $height - (int) ceil($shape->bottomBand()));

        return self::$outsides[$key] = PathRasterizer::rasterize($contours, new PixelBounds(0, 0, $width, $topBand), true)
            + PathRasterizer::rasterize($contours, new PixelBounds(0, $bottomBand, $width, $height), true);
    }
}
