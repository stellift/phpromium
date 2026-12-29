<?php

declare(strict_types=1);

namespace Phpromium\Paint\Filter;

use Phpromium\Graphics\GaussianBlur;
use Phpromium\Graphics\LayerPixels;
use Phpromium\Graphics\PackedPixels;
use Phpromium\Paint\Style\Shadow;

final class DropShadowFilter implements LayerFilter
{
    public function __construct(private readonly Shadow $shadow) {}

    public function reach(): float
    {
        return $this->shadow->blur * BlurFilter::REACH + max(abs($this->shadow->offsetX), abs($this->shadow->offsetY));
    }

    public function apply(LayerPixels $pixels, float $scale): LayerPixels
    {
        $shadow = new LayerPixels($pixels->width, $pixels->height, $this->silhouette($pixels->rows));
        $shadow = GaussianBlur::apply($shadow, $this->shadow->blur * $scale)
            ->movedBy((int) round($this->shadow->offsetX * $scale), (int) round($this->shadow->offsetY * $scale));
        $rows = [];
        foreach ($pixels->rows as $y => $row) {
            $rows[] = PackedPixels::composeTransparent($shadow->rows[$y], $row);
        }

        return new LayerPixels($pixels->width, $pixels->height, $rows);
    }

    /**
     * @param list<string> $rows
     * @return list<string>
     */
    private function silhouette(array $rows): array
    {
        [$red, $green, $blue, $opacity] = $this->shadow->color;
        $colors = [];
        for ($alpha = 0; $alpha < 256; $alpha++) {
            $weight = $alpha * $opacity / 255;
            $colors[] = (int) round(255 * $weight) << 24 | (int) round($red * $weight) << 16 | (int) round($green * $weight) << 8 | (int) round($blue * $weight);
        }

        return array_map(static function (string $row) use ($colors): string {
            $pixels = [];
            foreach (unpack('V*', $row) as $pixel) {
                $pixels[] = $colors[$pixel >> 24];
            }

            return pack('V*', ...$pixels);
        }, $rows);
    }
}
