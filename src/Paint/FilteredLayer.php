<?php

declare(strict_types=1);

namespace Phpromium\Paint;

use Phpromium\Graphics\AffineTransform;
use Phpromium\Graphics\Canvas;
use Phpromium\Graphics\LayerPixels;
use Phpromium\Graphics\PixelBounds;
use Phpromium\Layout\Display\DisplayItem;
use Phpromium\Layout\Display\PushEffectItem;
use Phpromium\Paint\Filter\LayerFilter;
use Phpromium\Paint\Style\GroupEffects;
use WeakMap;

final class FilteredLayer
{
    private const MAX_CACHED_PIXELS = 2_000_000;

    /** @var ?WeakMap<DisplayItem,array{list<float>,array<string,array>,LayerPixels}> */
    private static ?WeakMap $cache = null;

    /** @param array<string,array> $images */
    public function __construct(
        private readonly Canvas $canvas,
        private readonly array $images,
        private readonly string $imageNamespace,
        private readonly ScrollView $view,
    ) {}

    /**
     * @param list<DisplayItem> $items
     * @param list<LayerFilter> $filters
     */
    public function paint(array $items, int $start, int $end, array $filters): void
    {
        $extent = LayerExtent::measure($items, $start, $end, $this->view->offset);
        if ($extent === null) {
            return;
        }
        $transform = $this->canvas->transform;
        $reach = (int) ceil(GroupEffects::reachOf($filters) * $transform->a);
        [$left, $top, $right, $bottom] = $transform->boundsOf($extent->left, $extent->top, $extent->right, $extent->bottom);
        $area = PixelBounds::around($left, $top, $right, $bottom)->grownBy($reach);
        $clip = $this->canvas->clip;
        if ($area->intersect($clip)->isEmpty()) {
            return;
        }
        if (($area->right - $area->left) * ($area->bottom - $area->top) > self::MAX_CACHED_PIXELS || self::followsScroll($items, $start, $end)) {
            $area = $area->intersect($clip->grownBy($reach));
            $pixels = $this->render($items, $start, $end, $filters, $area);
        } else {
            $placement = [$transform->a, $left - $area->left, $top - $area->top, $right - $left, $bottom - $top, ...self::innerScrolls($items, $start, $end)];
            $pixels = $this->renderOnce($items, $start, $end, $filters, $area, $placement);
        }
        $this->canvas->drawSource($area->left, $area->top, $pixels);
    }

    /**
     * @param list<DisplayItem> $items
     * @param list<LayerFilter> $filters
     * @param list<float> $placement
     */
    private function renderOnce(array $items, int $start, int $end, array $filters, PixelBounds $area, array $placement): LayerPixels
    {
        self::$cache ??= new WeakMap();
        [$cachedPlacement, $cachedImages, $pixels] = self::$cache[$items[$start]] ?? [null, null, null];
        if ($pixels === null || $cachedPlacement !== $placement || $cachedImages !== $this->images) {
            $pixels = $this->render($items, $start, $end, $filters, $area);
            self::$cache[$items[$start]] = [$placement, $this->images, $pixels];
        }

        return $pixels;
    }

    /**
     * @param list<DisplayItem> $items
     * @param list<LayerFilter> $filters
     */
    private function render(array $items, int $start, int $end, array $filters, PixelBounds $area): LayerPixels
    {
        $transform = $this->canvas->transform;
        $pixels = LayerPixels::capture($area->right - $area->left, $area->bottom - $area->top, function (Canvas $layer) use ($items, $start, $end, $area, $transform): void {
            $layer->transform = AffineTransform::translation(-$area->left, -$area->top)->after($transform);
            (new DisplayListPainter($layer, $this->images, $this->imageNamespace, $this->view, true))->paint($items, $start, $end);
        });
        foreach ($filters as $filter) {
            $pixels = $filter->apply($pixels, $transform->a);
        }

        return $pixels;
    }

    /**
     * @param list<DisplayItem> $items
     * @return list<float>
     */
    private static function innerScrolls(array $items, int $start, int $end): array
    {
        $scrolls = [];
        for ($index = $start; $index < $end; $index++) {
            if ($items[$index] instanceof PushEffectItem) {
                array_push($scrolls, $items[$index]->scrollX, $items[$index]->scrollY);
            }
        }

        return $scrolls;
    }

    /** @param list<DisplayItem> $items */
    private static function followsScroll(array $items, int $start, int $end): bool
    {
        for ($index = $start; $index < $end; $index++) {
            if ($items[$index] instanceof PushEffectItem && ($items[$index]->isFixed || $items[$index]->sticky !== null)) {
                return true;
            }
        }

        return false;
    }
}
