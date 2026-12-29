<?php

declare(strict_types=1);

namespace Phpromium\Paint;

use Phpromium\Graphics\AffineTransform;
use Phpromium\Graphics\Canvas;
use Phpromium\Graphics\LayerPixels;
use Phpromium\Graphics\PixelBounds;
use Phpromium\Layout\Display\DisplayItem;
use Phpromium\Layout\Display\PushEffectItem;

final class TransformedLayer
{
    private const MAX_SCALE = 4.0;
    private const MAX_SIDE = 3000;

    /** @param array<string,array> $images */
    public function __construct(
        private readonly Canvas $canvas,
        private readonly array $images,
        private readonly string $imageNamespace,
        private readonly ScrollView $view,
    ) {}

    /** @param list<DisplayItem> $items */
    public function paint(array $items, int $start, int $end, AffineTransform $matrix): void
    {
        $toDevice = $this->canvas->transform->after($matrix);
        $inverse = $toDevice->inverse();
        $bounds = $inverse === null ? null : LayerExtent::measure($items, $start, $end, $this->view->offset);
        if ($bounds === null) {
            return;
        }
        $bounds = $bounds->intersect($this->visibleArea($inverse));
        if ($bounds->isEmpty()) {
            return;
        }
        $scale = min(self::MAX_SCALE, max(1.0, hypot($toDevice->a, $toDevice->b), hypot($toDevice->c, $toDevice->d)));
        $scale = min($scale, self::MAX_SIDE / max($bounds->right - $bounds->left, $bounds->bottom - $bounds->top));
        $toLayer = new AffineTransform($scale, 0.0, 0.0, $scale, -$bounds->left * $scale, -$bounds->top * $scale);
        $width = (int) ceil(($bounds->right - $bounds->left) * $scale);
        $height = (int) ceil(($bounds->bottom - $bounds->top) * $scale);
        $items[$start] = self::withoutPlacement($items[$start]);
        $pixels = LayerPixels::capture($width, $height, function (Canvas $layer) use ($items, $start, $end, $toLayer): void {
            $layer->transform = $toLayer;
            $painter = new DisplayListPainter($layer, $this->images, $this->imageNamespace, $this->view, true);
            $painter->paint($items, $start, $end + 1);
        });
        $pixels->drawOn($this->canvas, $toLayer->after($inverse));
    }

    private static function withoutPlacement(PushEffectItem $effect): PushEffectItem
    {
        return new PushEffectItem(
            $effect->x,
            $effect->y,
            $effect->width,
            $effect->height,
            $effect->node,
            $effect->clipRadii,
            $effect->opacity,
            scrollX: $effect->scrollX,
            scrollY: $effect->scrollY,
            contentWidth: $effect->contentWidth,
            contentHeight: $effect->contentHeight,
            effects: $effect->effects,
        );
    }

    private function visibleArea(AffineTransform $inverse): PixelBounds
    {
        $clip = $this->canvas->clip;

        return PixelBounds::around(...$inverse->boundsOf($clip->left, $clip->top, $clip->right, $clip->bottom));
    }
}
