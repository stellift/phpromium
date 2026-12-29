<?php

declare(strict_types=1);

namespace Phpromium\Paint;

use Phpromium\Graphics\Canvas;
use Phpromium\Graphics\LayerPixels;
use Phpromium\Graphics\PixelBounds;
use Phpromium\Graphics\RoundedRectangle;
use Phpromium\Paint\Filter\LayerFilter;
use Phpromium\Paint\Style\GroupEffects;

final class BackdropFilterPainter
{
    private const BYTES_PER_PIXEL = 4;

    public function __construct(private readonly Canvas $canvas) {}

    /** @param list<LayerFilter> $filters */
    public function paint(RoundedRectangle $shape, array $filters): void
    {
        $area = PixelBounds::around($shape->left, $shape->top, $shape->right, $shape->bottom)->intersect(new PixelBounds(0, 0, $this->canvas->width, $this->canvas->height));
        if ($area->intersect($this->canvas->clip)->isEmpty()) {
            return;
        }
        $scale = $this->canvas->transform->a;
        $margin = (int) ceil(GroupEffects::reachOf($filters) * $scale);
        $pixels = $this->copyWithMargin($area, $margin);
        foreach ($filters as $filter) {
            $pixels = $filter->apply($pixels, $scale);
        }
        $this->canvas->clipped($shape, fn() => $this->canvas->drawSource($area->left - $margin, $area->top - $margin, $pixels));
    }

    private function copyWithMargin(PixelBounds $area, int $margin): LayerPixels
    {
        $width = $area->right - $area->left;
        $opaque = str_repeat("\0\0\0\xff", $width + 2 * $margin);
        $rows = [];
        for ($y = $area->top; $y < $area->bottom; $y++) {
            $row = substr($this->canvas->rows[$y], $area->left * self::BYTES_PER_PIXEL, $width * self::BYTES_PER_PIXEL);
            $rows[] = (str_repeat(substr($row, 0, self::BYTES_PER_PIXEL), $margin) . $row . str_repeat(substr($row, -self::BYTES_PER_PIXEL), $margin)) | $opaque;
        }
        $rows = [...array_fill(0, $margin, $rows[0]), ...$rows, ...array_fill(0, $margin, $rows[count($rows) - 1])];

        return new LayerPixels($width + 2 * $margin, count($rows), $rows);
    }
}
