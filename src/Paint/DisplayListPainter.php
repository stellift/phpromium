<?php

declare(strict_types=1);

namespace Phpromium\Paint;

use Phpromium\Graphics\AffineTransform;
use Phpromium\Graphics\Canvas;
use Phpromium\Graphics\GrayMask;
use Phpromium\Graphics\PackedPixels;
use Phpromium\Graphics\PixelBounds;
use Phpromium\Graphics\RoundedClip;
use Phpromium\Graphics\RoundedRectangle;
use Phpromium\Layout\Display\BorderItem;
use Phpromium\Layout\Display\BoxItem;
use Phpromium\Layout\Display\DisplayItem;
use Phpromium\Layout\Display\ImageItem;
use Phpromium\Layout\Display\PopEffectItem;
use Phpromium\Layout\Display\PushEffectItem;
use Phpromium\Layout\Display\RectangleItem;
use Phpromium\Layout\Display\SvgItem;
use Phpromium\Layout\Display\TextItem;
use Phpromium\Paint\Style\GroupEffects;

final class DisplayListPainter
{
    private const WHITE = [255, 255, 255, 1.0];

    private readonly BoxDecorationPainter $boxes;
    private readonly TextPainter $texts;
    private readonly AffineTransform $rootTransform;
    private readonly PixelBounds $rootClip;
    /** @var list<EffectState> */
    private array $states = [];
    private bool $isPinned = false;

    /** @param array<string,array> $images */
    public function __construct(
        private readonly Canvas $canvas,
        private readonly array $images,
        private readonly string $imageNamespace,
        private readonly ScrollView $view,
        private bool $isTransformed = false,
    ) {
        $this->boxes = new BoxDecorationPainter($canvas, $images, $imageNamespace);
        $this->texts = new TextPainter($canvas);
        $this->rootTransform = $canvas->transform;
        $this->rootClip = $canvas->clip;
    }

    /**
     * @param list<DisplayItem> $items
     * @param array<int,array{int,float,float}> $runs
     */
    public function paint(array $items, int $start, int $end, array $runs = []): void
    {
        $offset = $this->view->offset;
        for ($index = $start; $index < $end; $index++) {
            if (isset($runs[$index]) && $this->isRunOutside($runs[$index], $offset)) {
                $index = $runs[$index][0] - 1;
                continue;
            }
            $item = $items[$index];
            if ($item instanceof PushEffectItem) {
                $index = $this->enter($items, $index);
            } elseif ($item instanceof PopEffectItem) {
                $this->leave();
            } elseif ($item->isVisible() && $this->isInsideClip($item, $offset)) {
                $item instanceof BoxItem && $item->decoration->clipsToText()
                    ? $this->boxes->paintBox($item, $offset, static fn(Canvas $mask) => TextSilhouette::paint($mask, $items, $index, $offset))
                    : $this->paintItem($item, $offset);
            }
        }
    }

    /** @param array{int,float,float} $run */
    private function isRunOutside(array $run, float $offset): bool
    {
        $transform = $this->canvas->transform;
        $clip = $this->canvas->clip;

        return $transform->d * ($run[1] + $offset) + $transform->f > $clip->bottom
            || $transform->d * ($run[2] + $offset) + $transform->f < $clip->top;
    }

    private function isInsideClip(DisplayItem $item, float $offset): bool
    {
        $transform = $this->canvas->transform;
        $clip = $this->canvas->clip;
        $reach = $item->reach();
        $top = $transform->d * ($item->y - $reach + $offset) + $transform->f;
        $left = $transform->a * ($item->x - $reach) + $transform->e;

        return $top <= $clip->bottom
            && $top + $transform->d * ($item->height + 2 * $reach) >= $clip->top
            && $left <= $clip->right
            && $left + $transform->a * ($item->width + 2 * $reach) >= $clip->left;
    }

    private function paintItem(DisplayItem $item, float $offset): void
    {
        match (true) {
            $item instanceof TextItem => $this->texts->paint($item, $offset),
            $item instanceof BoxItem => $this->boxes->paintBox($item, $offset),
            $item instanceof RectangleItem => $this->canvas->fillRect($item->x, $item->y + $offset, $item->width, $item->height, $item->color),
            $item instanceof BorderItem => $this->boxes->paintBorders($item, $offset),
            $item instanceof SvgItem => $item->paint($this->canvas, $offset),
            $item instanceof ImageItem => $this->paintImage($item, $offset),
        };
    }

    private function paintImage(ImageItem $item, float $offset): void
    {
        $this->canvas->drawImage($item->x, $item->y + $offset, $item->width, $item->height, $this->images[$item->source], md5($this->imageNamespace . $item->source));
    }

    /** @param list<DisplayItem> $items */
    private function enter(array $items, int $index): int
    {
        $canvas = $this->canvas;
        $effect = $items[$index];
        $clip = $canvas->clip;
        $transform = $canvas->transform;
        $isPinned = $this->isPinned;
        $isTransformed = $this->isTransformed;
        if ($effect->isFixed && !$isTransformed) {
            $canvas->clip = $this->rootClip;
            $canvas->transform = $this->rootTransform->after(AffineTransform::translation(0, $this->view->scroll));
            $this->isPinned = true;
        } elseif ($effect->sticky !== null && !$isPinned) {
            $canvas->transform = $transform->after(AffineTransform::translation(0, $this->view->stickyShift($effect)));
        }
        if ($effect->transform !== null) {
            $matrix = $this->matrixOnCanvas($effect);
            if (!$matrix->isUniformScale()) {
                $end = self::matchingPop($items, $index);
                if ($effect->opacity > 0) {
                    $layer = new TransformedLayer($canvas, $this->images, $this->imageNamespace, $this->view);
                    $layer->paint($items, $index, $end, $matrix);
                }
                $canvas->clip = $clip;
                $canvas->transform = $transform;
                $this->isPinned = $isPinned;
                return $end;
            }
            $canvas->transform = $canvas->transform->after($matrix);
            $this->isTransformed = true;
        }
        $masks = $effect->effects === null ? [] : $this->createMasks($effect, $effect->effects);
        $corners = $effect->clipRadii === null ? null : $this->applyClip($effect);
        $canvas->transform = $canvas->transform->after(AffineTransform::translation(-$effect->scrollX, -$effect->scrollY));
        $backdrop = $effect->opacity < 1 ? $canvas->rows : null;
        $this->states[] = new EffectState($clip, $transform, $isPinned, $isTransformed, $corners, $masks, $backdrop, $effect);
        if ($canvas->clip->isEmpty() || $effect->opacity <= 0) {
            $this->leave();
            return self::matchingPop($items, $index);
        }

        return $effect->effects === null ? $index : $this->applyFilters($items, $index, $effect->effects);
    }

    /** @param list<DisplayItem> $items */
    private function applyFilters(array $items, int $index, GroupEffects $effects): int
    {
        if ($effects->backdropFilters !== []) {
            $box = $items[$index];
            $shape = $this->boxes->shape($effects->radii, $box->x, $box->y + $this->view->offset, $box->width, $box->height);
            (new BackdropFilterPainter($this->canvas))->paint($shape, $effects->backdropFilters);
        }
        if ($effects->filters === []) {
            return $index;
        }
        $end = self::matchingPop($items, $index);
        (new FilteredLayer($this->canvas, $this->images, $this->imageNamespace, $this->view))->paint($items, $index + 1, $end, $effects->filters);
        $this->leave();

        return $end;
    }

    /** @return list<GrayMask> */
    private function createMasks(PushEffectItem $box, GroupEffects $effects): array
    {
        $canvas = $this->canvas;
        $offset = $this->view->offset;
        $masks = [];
        if ($effects->clip !== null) {
            [$left, $top, $right, $bottom] = $effects->clip->bounds();
            [$left, $top, $right, $bottom] = $canvas->transform->boundsOf($left, $top + $offset, $right, $bottom + $offset);
            $canvas->clip = $canvas->clip->intersect(PixelBounds::around($left, $top, $right, $bottom));
            $isAligned = $effects->clip->isRectangular() && array_all([$left, $top, $right, $bottom], static fn(float $edge) => $edge === floor($edge));
            if (!$isAligned && !$canvas->clip->isEmpty()) {
                $masks[] = new GrayMask($canvas, $canvas->clip, static function (Canvas $mask) use ($effects, $offset): void {
                    $mask->transform = $mask->transform->after(AffineTransform::translation(0, $offset));
                    $mask->fillPath($effects->clip->contours, self::WHITE, $effects->clip->isEvenOdd);
                });
            }
        }
        if ($effects->mask !== null) {
            $area = [$box->x, $box->y + $offset, $box->width, $box->height];
            $shape = $this->boxes->shape(null, ...$area);
            $canvas->clip = $canvas->clip->intersect(PixelBounds::around($shape->left, $shape->top, $shape->right, $shape->bottom));
            if (!$canvas->clip->isEmpty()) {
                $masks[] = new GrayMask($canvas, $canvas->clip, function (Canvas $mask) use ($effects, $area): void {
                    $painter = new BoxDecorationPainter($mask, $this->images, $this->imageNamespace, true);
                    $painter->paintLayers($effects->mask, $painter->shape(null, ...$area), $area);
                });
            }
        }

        return $masks;
    }

    private function matrixOnCanvas(PushEffectItem $effect): AffineTransform
    {
        $offset = $this->view->offset;

        return AffineTransform::translation(0, $offset)
            ->after(new AffineTransform(...$effect->transform))
            ->after(AffineTransform::translation(0, -$offset));
    }

    private function applyClip(PushEffectItem $effect): ?RoundedClip
    {
        $top = $effect->y + $this->view->offset;
        $shape = RoundedRectangle::withCircularCorners($effect->x, $top, $effect->x + $effect->width, $top + $effect->height, $effect->clipRadii)
            ->transformedBy($this->canvas->transform);
        $this->canvas->clip = $this->canvas->clip->intersect(new PixelBounds((int) $shape->left, (int) $shape->top, (int) $shape->right, (int) $shape->bottom));

        return $shape->isRounded && !$this->canvas->clip->isEmpty() ? new RoundedClip($this->canvas, $shape) : null;
    }

    private function leave(): void
    {
        $state = array_pop($this->states);
        if ($state === null) {
            return;
        }
        if ($state->effect->contentHeight > $state->effect->height || $state->effect->contentWidth > $state->effect->width) {
            InnerScrollbars::paint($this->canvas, $state->effect, $this->view->offset);
        }
        $state->corners?->restoreOutside();
        foreach ($state->masks as $mask) {
            $mask->apply();
        }
        if ($state->backdrop !== null) {
            $this->fadeInto($state->backdrop, $state->effect->opacity);
        }
        $this->canvas->clip = $state->clip;
        $this->canvas->transform = $state->transform;
        $this->isPinned = $state->isPinned;
        $this->isTransformed = $state->isTransformed;
    }

    /** @param list<string> $backdrop */
    private function fadeInto(array $backdrop, float $opacity): void
    {
        $weight = (int) round($opacity * PackedPixels::FULL_WEIGHT);
        $clip = $this->canvas->clip;
        $before = $painted = $faded = '';
        for ($y = $clip->top; $y < $clip->bottom; $y++) {
            if ($this->canvas->rows[$y] === $backdrop[$y]) {
                continue;
            }
            if ($this->canvas->rows[$y] !== $painted || $backdrop[$y] !== $before) {
                $painted = $this->canvas->rows[$y];
                $before = $backdrop[$y];
                $faded = PackedPixels::mix($before, $painted, $weight);
            }
            $this->canvas->rows[$y] = $faded;
        }
    }

    /** @param list<DisplayItem> $items */
    private static function matchingPop(array $items, int $index): int
    {
        $depth = 0;
        for ($last = count($items) - 1; $index <= $last; $index++) {
            $depth += match (true) {
                $items[$index] instanceof PushEffectItem => 1,
                $items[$index] instanceof PopEffectItem => -1,
                default => 0,
            };
            if ($depth === 0) {
                return $index;
            }
        }

        return $last;
    }
}
