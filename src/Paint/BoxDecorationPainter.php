<?php

declare(strict_types=1);

namespace Phpromium\Paint;

use Closure;
use Phpromium\Graphics\Canvas;
use Phpromium\Graphics\GrayMask;
use Phpromium\Graphics\PixelBounds;
use Phpromium\Graphics\RoundedRectangle;
use Phpromium\Graphics\ShadowPainter;
use Phpromium\Layout\Display\BorderItem;
use Phpromium\Layout\Display\BoxItem;
use Phpromium\Paint\Style\BoxDecoration;
use Phpromium\Paint\Style\CornerRadii;
use Phpromium\Paint\Style\Shadow;

final class BoxDecorationPainter
{
    private readonly BackgroundPainter $backgrounds;
    private readonly BorderPainter $borders;

    /** @param array<string,array> $images */
    public function __construct(private readonly Canvas $canvas, array $images, string $imageNamespace, bool $isMask = false)
    {
        $this->backgrounds = new BackgroundPainter($canvas, $images, $imageNamespace, $isMask);
        $this->borders = new BorderPainter($canvas);
    }

    /** @param ?Closure(Canvas): void $paintText draws the text that clips the background */
    public function paintBox(BoxItem $item, float $offset, ?Closure $paintText = null): void
    {
        $decoration = $item->decoration;
        $area = [$item->x, $item->y + $offset, $item->width, $item->height];
        $shape = $this->shape($decoration->radii, ...$area);
        foreach (array_reverse($decoration->shadows) as $shadow) {
            if (!$shadow->isInset) {
                $this->paintOuterShadow($shadow, $shape);
            }
        }
        if ($item->color !== null && $item->color[3] > 0) {
            $paintColor = fn() => $this->canvas->fillRounded($this->insetShape($shape, $decoration->insets($decoration->colorClip)), $item->color);
            $decoration->colorClip === 'text' ? $this->paintThroughText($shape, $paintColor, $paintText) : $paintColor();
        }
        $whole = $item->slice === null ? $area : [$item->x - $item->slice->offset, $area[1], $item->slice->totalWidth, $item->height];
        $this->paintLayers($decoration, $shape, $whole, $paintText, $item->node->style['color-scheme'] ?? 'normal');
        foreach (array_reverse($decoration->shadows) as $shadow) {
            if ($shadow->isInset) {
                $this->paintInsetShadow($shadow, $this->insetShape($shape, $decoration->borders));
            }
        }
    }

    /**
     * @param array{float,float,float,float} $area
     * @param ?Closure(Canvas): void $paintText
     */
    public function paintLayers(BoxDecoration $decoration, RoundedRectangle $shape, array $area, ?Closure $paintText = null, string $colorScheme = 'normal'): void
    {
        foreach (array_reverse($decoration->layers) as $layer) {
            [$top, $right, $bottom, $left] = $decoration->insets($layer->origin);
            $clip = $this->insetShape($shape, $decoration->insets($layer->clip));
            $positioningArea = [$area[0] + $left, $area[1] + $top, $area[2] - $left - $right, $area[3] - $top - $bottom];
            $paintLayer = fn() => $this->backgrounds->paint($layer, $clip, $positioningArea, $decoration->fontSize, $colorScheme);
            $layer->clip === 'text' ? $this->paintThroughText($shape, $paintLayer, $paintText) : $paintLayer();
        }
    }

    /**
     * @param Closure(): void $paintBackground
     * @param ?Closure(Canvas): void $paintText
     */
    private function paintThroughText(RoundedRectangle $shape, Closure $paintBackground, ?Closure $paintText): void
    {
        $area = PixelBounds::around($shape->left, $shape->top, $shape->right, $shape->bottom)->intersect($this->canvas->clip);
        if ($paintText === null || $area->isEmpty()) {
            return;
        }
        $mask = new GrayMask($this->canvas, $area, $paintText);
        $paintBackground();
        $mask->apply();
    }

    public function paintBorders(BorderItem $item, float $offset): void
    {
        $outset = $item->outset;
        $shape = $this->shape($item->borders->radii, $item->x, $item->y + $offset, $item->width, $item->height);
        if ($outset !== 0.0) {
            $outset = -round($outset * $this->canvas->transform->a);
            $shape = $shape->inset($outset, $outset, $outset, $outset);
        }
        $this->borders->paint($shape, $item->borders->edges);
    }

    public function shape(?CornerRadii $radii, float $left, float $top, float $width, float $height): RoundedRectangle
    {
        $shape = $radii === null
            ? new RoundedRectangle($left, $top, $left + $width, $top + $height)
            : $radii->shape($left, $top, $width, $height);

        return $shape->transformedBy($this->canvas->transform);
    }

    /** @param array{float,float,float,float} $insets */
    private function insetShape(RoundedRectangle $shape, array $insets): RoundedRectangle
    {
        $scale = $this->canvas->transform->a;
        $insets = array_map(static fn(float $inset) => $inset > 0 ? max(1.0, round($inset * $scale)) : 0.0, $insets);

        return array_sum($insets) > 0 ? $shape->inset(...$insets) : $shape;
    }

    private function paintOuterShadow(Shadow $shadow, RoundedRectangle $box): void
    {
        $scale = $this->canvas->transform->a;
        $spread = -$shadow->spread * $scale;
        $shape = $box->inset($spread, $spread, $spread, $spread)->movedBy($shadow->offsetX * $scale, $shadow->offsetY * $scale);
        if ($shape->width() > 0 && $shape->height() > 0) {
            (new ShadowPainter($this->canvas, $shadow->color))->paintOutside($shape, $shadow->deviation * $scale, $box);
        }
    }

    private function paintInsetShadow(Shadow $shadow, RoundedRectangle $box): void
    {
        $scale = $this->canvas->transform->a;
        $spread = $shadow->spread * $scale;
        $opening = $box->inset($spread, $spread, $spread, $spread)->movedBy($shadow->offsetX * $scale, $shadow->offsetY * $scale);
        $painter = new ShadowPainter($this->canvas, $shadow->color);
        $this->canvas->clipped($box, static fn() => $painter->paintInside($opening, $shadow->deviation * $scale, $box));
    }
}
