<?php

declare(strict_types=1);

namespace Phpromium\Graphics;

use Closure;

final class GrayMask
{
    private const BYTES_PER_PIXEL = 4;
    private const BLACK = [0, 0, 0, 1.0];

    /** @var list<string> */
    private readonly array $backdrop;
    private readonly Canvas $weights;

    /** @param Closure(Canvas): void $paintWeights */
    public function __construct(private readonly Canvas $canvas, private readonly PixelBounds $area, Closure $paintWeights)
    {
        $this->backdrop = array_slice($canvas->rows, $area->top, $area->bottom - $area->top);
        $this->weights = new Canvas($area->right - $area->left, $area->bottom - $area->top);
        $this->weights->fillRect(0, 0, $this->weights->width, $this->weights->height, self::BLACK);
        $this->weights->transform = AffineTransform::translation(-$area->left, -$area->top)->after($canvas->transform);
        $paintWeights($this->weights);
    }

    public function apply(): void
    {
        $offset = $this->area->left * self::BYTES_PER_PIXEL;
        $length = $this->weights->width * self::BYTES_PER_PIXEL;
        $colors = str_repeat("\xff\xff\xff\0", $this->weights->width);
        $hidden = str_repeat("\0", $length);
        $previous = [];
        $masked = '';
        foreach ($this->weights->rows as $row => $weights) {
            $y = $this->area->top + $row;
            $weights &= $colors;
            if ($weights === $colors) {
                continue;
            }
            $backdrop = substr($this->backdrop[$row], $offset, $length);
            if ($weights === $hidden) {
                $masked = $backdrop;
                $previous = [];
            } else {
                $current = [$backdrop, substr($this->canvas->rows[$y], $offset, $length), $weights];
                if ($current !== $previous) {
                    $masked = PackedPixels::mixByWeights(...$current);
                    $previous = $current;
                }
            }
            $this->canvas->rows[$y] = substr_replace($this->canvas->rows[$y], $masked, $offset, $length);
        }
    }
}
