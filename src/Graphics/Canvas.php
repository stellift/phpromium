<?php

declare(strict_types=1);

namespace Phpromium\Graphics;

use Closure;

final class Canvas
{
    private const BYTES_PER_PIXEL = 4;
    private const MIN_TEXT_SIZE = 0.5;
    private const MAX_IMAGE_WIDTH = 4000;
    private const MAX_IMAGE_HEIGHT = 8000;

    /** @var list<string> */
    public array $rows;
    public PixelBounds $clip;
    public AffineTransform $transform;

    public function __construct(public readonly int $width, public readonly int $height)
    {
        $this->rows = array_fill(0, $height, str_repeat("\xff", $width * self::BYTES_PER_PIXEL));
        $this->resetState();
    }

    public function resetState(int $top = 0): void
    {
        $this->clip = new PixelBounds(0, $top, $this->width, $this->height);
        $this->transform = new AffineTransform();
    }

    /** @param array{int,int,int,int|float} $color */
    public function fillRect(float $x, float $y, float $width, float $height, array $color): void
    {
        [$left, $top, $right, $bottom] = $this->transform->boundsOf($x, $y, $x + $width, $y + $height);
        $this->fillPixels(new PixelBounds((int) round($left), (int) round($top), (int) round($right), (int) round($bottom)), $color);
    }

    /** @param array{int,int,int,int|float} $color */
    private function fillPixels(PixelBounds $area, array $color): void
    {
        $area = $area->intersect($this->clip);
        $weight = (int) round($color[3] * PathRasterizer::FULL_COVERAGE);
        if ($area->isEmpty() || $weight <= 0) {
            return;
        }
        $offset = $area->left * self::BYTES_PER_PIXEL;
        $length = ($area->right - $area->left) * self::BYTES_PER_PIXEL;
        $isFullRow = $length === $this->width * self::BYTES_PER_PIXEL;
        $isOpaque = $weight >= PathRasterizer::FULL_COVERAGE;
        $before = '';
        $pixels = PixelBlender::tint(str_repeat("\0", $length), $color, $weight);
        for ($y = $area->top; $y < $area->bottom; $y++) {
            if (!$isOpaque) {
                $current = $isFullRow ? $this->rows[$y] : substr($this->rows[$y], $offset, $length);
                if ($current !== $before) {
                    $before = $current;
                    $pixels = PixelBlender::tint($current, $color, $weight);
                }
            }
            $this->rows[$y] = $isFullRow ? $pixels : substr_replace($this->rows[$y], $pixels, $offset, $length);
        }
    }

    /**
     * @param list<list<array{float,float}>> $contours
     * @param array{int,int,int,int|float} $color
     */
    public function fillPath(array $contours, array $color, bool $isEvenOdd = false): void
    {
        $contours = array_map($this->transformContour(...), $contours);
        $this->fillSpans(PathRasterizer::rasterize($contours, $this->clip, $isEvenOdd), $color);
    }

    /**
     * @param list<array{float,float}> $points
     * @return list<array{float,float}>
     */
    private function transformContour(array $points): array
    {
        $transformed = [];
        foreach ($points as [$x, $y]) {
            $transformed[] = $this->transform->apply($x, $y);
        }

        return $transformed;
    }

    /**
     * @param array<int,list<array{int,int,int}>> $spanRows
     * @param array{int,int,int,int|float} $color
     */
    private function fillSpans(array $spanRows, array $color): void
    {
        $alpha = $color[3];
        foreach ($spanRows as $y => $spans) {
            foreach ($spans as [$start, $end, $coverage]) {
                $offset = $start * self::BYTES_PER_PIXEL;
                $length = ($end - $start) * self::BYTES_PER_PIXEL;
                $pixels = PixelBlender::tint(substr($this->rows[$y], $offset, $length), $color, (int) round($coverage * $alpha));
                $this->rows[$y] = substr_replace($this->rows[$y], $pixels, $offset, $length);
            }
        }
    }

    /** @param array{int,int,int,int|float} $color */
    public function drawText(float $x, float $baseline, string $text, Font $font, float $size, array $color, float $letterSpacing = 0.0): void
    {
        [$x, $baseline] = $this->transform->apply($x, $baseline);
        $scale = $this->transform->d;
        if ($size * abs($scale) < self::MIN_TEXT_SIZE) {
            return;
        }
        TextRenderer::draw($this, $x, (int) floor($baseline + 0.5), $text, $font, $size * $scale, $color, $letterSpacing * $scale);
    }

    /** @param array{w:int,h:int,rows:list<string>,alpha:bool} $image */
    public function drawImage(float $x, float $y, float $width, float $height, array $image, string $key): void
    {
        [$left, $top, $right, $bottom] = $this->transform->boundsOf($x, $y, $x + $width, $y + $height);
        $left = (int) round($left);
        $top = (int) round($top);
        $width = (int) min(self::MAX_IMAGE_WIDTH, round($right) - $left);
        $height = (int) min(self::MAX_IMAGE_HEIGHT, round($bottom) - $top);
        if ($width >= 1 && $height >= 1 && $this->clip->overlaps($left, $top, $left + $width, $top + $height)) {
            $this->drawSource($left, $top, PixelSourceCache::get("$key:{$image['w']}:{$image['h']}:$width:$height", static fn() => new ScaledImage($image, $width, $height)));
        }
    }

    public function drawSource(int $left, int $top, PixelSource $source): void
    {
        $area = $this->clip->intersect(new PixelBounds($left, $top, $left + $source->width(), $top + $source->height()));
        if ($area->isEmpty()) {
            return;
        }
        $sourceOffset = ($area->left - $left) * self::BYTES_PER_PIXEL;
        $offset = $area->left * self::BYTES_PER_PIXEL;
        $length = ($area->right - $area->left) * self::BYTES_PER_PIXEL;
        $isOpaque = $source->isOpaque();
        $previousForeground = $previousBackground = $composed = '';
        for ($y = $area->top; $y < $area->bottom; $y++) {
            $pixels = substr($source->row($y - $top), $sourceOffset, $length);
            if (!$isOpaque) {
                $background = substr($this->rows[$y], $offset, $length);
                if ($pixels !== $previousForeground || $background !== $previousBackground) {
                    $composed = PackedPixels::compose($background, $pixels);
                    $previousForeground = $pixels;
                    $previousBackground = $background;
                }
                $pixels = $composed;
            }
            $this->rows[$y] = substr_replace($this->rows[$y], $pixels, $offset, $length);
        }
    }

    /** @param array{int,int,int,int|float} $color */
    public function fillRounded(RoundedRectangle $shape, array $color): void
    {
        $area = new PixelBounds((int) $shape->left, (int) $shape->top, (int) $shape->right, (int) $shape->bottom);
        if (!$shape->isRounded) {
            $this->fillPixels($area, $color);
            return;
        }
        $clip = $this->clip;
        $topBand = min($area->bottom, $area->top + (int) ceil($shape->topBand()));
        $bottomBand = max($topBand, $area->bottom - (int) ceil($shape->bottomBand()));
        $this->fillPixels(new PixelBounds($area->left, $topBand, $area->right, $bottomBand), $color);
        $contours = null;
        foreach ([[$area->top, $topBand], [$bottomBand, $area->bottom]] as [$start, $end]) {
            $band = $clip->intersect(new PixelBounds($area->left, $start, $area->right, $end));
            if (!$band->isEmpty()) {
                $contours ??= [$shape->contour()];
                $this->fillSpans(PathRasterizer::rasterize($contours, $band), $color);
            }
        }
    }

    /**
     * @param list<list<int>> $weightRows
     * @param array{int,int,int,int|float} $color
     */
    public function fillWeights(int $left, int $top, array $weightRows, array $color): void
    {
        $start = max($left, $this->clip->left);
        $end = min($left + count($weightRows[0] ?? []), $this->clip->right);
        if ($end <= $start) {
            return;
        }
        $offset = $start * self::BYTES_PER_PIXEL;
        $length = ($end - $start) * self::BYTES_PER_PIXEL;
        foreach ($weightRows as $row => $weights) {
            $y = $top + $row;
            if ($y >= $this->clip->top && $y < $this->clip->bottom) {
                $pixels = PixelBlender::tintByWeights(substr($this->rows[$y], $offset, $length), $color, array_slice($weights, $start - $left, $end - $start));
                $this->rows[$y] = substr_replace($this->rows[$y], $pixels, $offset, $length);
            }
        }
    }

    /** @param Closure(): void $paint */
    public function clipped(RoundedRectangle $shape, Closure $paint): void
    {
        $outer = $this->clip;
        $this->clip = $outer->intersect(new PixelBounds((int) $shape->left, (int) $shape->top, (int) $shape->right, (int) $shape->bottom));
        if (!$this->clip->isEmpty()) {
            $corners = $shape->isRounded ? new RoundedClip($this, $shape) : null;
            $paint();
            $corners?->restoreOutside();
        }
        $this->clip = $outer;
    }
}
