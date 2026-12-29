<?php

declare(strict_types=1);

namespace Phpromium\Layout\Painting;

use Phpromium\Layout\Box;
use Phpromium\Layout\Display\PushEffectItem;
use Phpromium\Layout\Fragment\BoxFragment;
use Phpromium\Layout\StyleLength;
use Phpromium\Paint\Style\GroupEffects;

final class EffectFactory
{
    private const UNBOUNDED = 1e6;
    private const SPREADING = ['box-shadow', 'text-shadow', 'filter', 'outline-style'];

    public static function position(BoxFragment $fragment, BoxFragment $parent, PaintScope $scope): ?PushEffectItem
    {
        $box = $fragment->box;
        if ($box->position === 'fixed') {
            return $scope->hasFixedContainer || self::isFixed($scope->fixed) ? null : new PushEffectItem($fragment->pageX, $fragment->pageY, $fragment->width, $fragment->height, $box->node, isFixed: true);
        }
        if ($box->position !== 'sticky' || $scope->scroller !== null || $scope->isInsideFixed) {
            return null;
        }
        $sticky = ['limit' => self::stickyLimit($fragment, $parent)];
        foreach (['top', 'bottom'] as $side) {
            $offset = $box->length($side, $parent->height);
            if ($offset !== null) {
                $sticky[$side] = $offset;
            }
        }

        return count($sticky) === 1 ? null : new PushEffectItem($fragment->pageX, $fragment->pageY, $fragment->width, $fragment->height, $box->node, sticky: $sticky);
    }

    private static function isFixed(?EffectChain $chain): bool
    {
        return array_any(EffectChain::pushes($chain), static fn(PushEffectItem $push) => $push->isFixed);
    }

    public static function stickyLimit(BoxFragment $fragment, BoxFragment $parent): float
    {
        $margin = $fragment->box->margin('bottom', $parent->width);

        return max($fragment->pageY, $parent->pageY + max($parent->height, $parent->naturalHeight) - $parent->edges->bottom - $margin - $fragment->height);
    }

    public static function group(BoxFragment $fragment): ?PushEffectItem
    {
        $box = $fragment->box;
        if ($box->isAnonymous) {
            return null;
        }
        $opacity = max(0.0, min(1.0, self::opacity($box)));
        $transform = $box->containsFixed() ? Transform::of($fragment) : null;
        $effects = GroupEffects::fromStyle($box->style, $fragment->geometry(), $fragment->height);
        if ($opacity === 1.0 && $transform === null && $effects === null) {
            return null;
        }

        return new PushEffectItem($fragment->pageX, $fragment->pageY, $fragment->width, $fragment->height, $box->node, opacity: $opacity, transform: $transform, effects: $effects);
    }

    private static function opacity(Box $box): float
    {
        $value = $box->style['opacity'] ?? 1;

        return (float) $value / (str_ends_with((string) $value, '%') ? 100 : 1);
    }

    public static function clip(BoxFragment $fragment): ?PushEffectItem
    {
        $box = $fragment->box;
        if ($box->isReplaced) {
            $radii = self::innerRadii($fragment);

            return array_sum($radii) > 0.0 ? self::clipTo($fragment, $radii, true, true) : null;
        }
        if ($box->isAnonymous || $box->isInline || !$box->isIsolated) {
            return null;
        }
        $clipsX = $box->overflow('x') !== 'visible';
        $clipsY = $box->overflow('y') !== 'visible';
        $isPaintContained = isset($box->style['contain']) && preg_match('/paint|content|strict/', $box->style['contain']) === 1;
        if (!$clipsX && !$clipsY && !$isPaintContained) {
            return null;
        }
        $radii = self::innerRadii($fragment);
        if ($box->isScrollContainer()) {
            self::limitScroll($fragment);
        }
        if (array_sum($radii) <= 0.0 && $box->node->scrollX === 0.0 && $box->node->scrollY === 0.0 && self::fits($fragment) && !self::hasSpreadingInk($fragment)) {
            return null;
        }

        return self::clipTo($fragment, $radii, $clipsX || $isPaintContained, $clipsY || $isPaintContained);
    }

    /** @param array{float,float,float,float} $radii */
    private static function clipTo(BoxFragment $fragment, array $radii, bool $clipsX, bool $clipsY): PushEffectItem
    {
        $node = $fragment->box->node;
        $scrolls = !$fragment->box->isReplaced && $fragment->box->isScrollContainer();

        return new PushEffectItem(
            $clipsX ? $fragment->pageX + $fragment->edges->borderLeft : -self::UNBOUNDED,
            $clipsY ? $fragment->pageY + $fragment->edges->borderTop : -self::UNBOUNDED,
            $clipsX ? $fragment->visibleWidth() : 2 * self::UNBOUNDED,
            $clipsY ? $fragment->visibleHeight() : 2 * self::UNBOUNDED,
            $node,
            clipRadii: $clipsX && $clipsY ? $radii : [0.0, 0.0, 0.0, 0.0],
            scrollX: $scrolls ? $node->scrollX : 0.0,
            scrollY: $scrolls ? $node->scrollY : 0.0,
            contentWidth: $scrolls ? $fragment->scrollableWidth() : 0.0,
            contentHeight: $scrolls ? $fragment->scrollableHeight() : 0.0,
        );
    }

    private static function limitScroll(BoxFragment $fragment): void
    {
        $node = $fragment->box->node;
        $node->scrollX = max(0.0, min($node->scrollX, $fragment->scrollableWidth() - $fragment->visibleWidth()));
        $node->scrollY = max(0.0, min($node->scrollY, $fragment->scrollableHeight() - $fragment->visibleHeight()));
    }

    private static function fits(BoxFragment $fragment): bool
    {
        $edges = $fragment->edges;

        return $fragment->overflowLeft >= 0.0 && $fragment->overflowTop >= 0.0
            && $fragment->overflowRight <= $fragment->width - $edges->borderRight
            && $fragment->overflowBottom <= $fragment->height - $edges->borderBottom;
    }

    private static function hasSpreadingInk(BoxFragment $fragment): bool
    {
        foreach ($fragment->children as $child) {
            if (array_any(self::SPREADING, static fn(string $property) => ($child->box->style[$property] ?? 'none') !== 'none')
                || ($child instanceof BoxFragment && self::hasSpreadingInk($child))) {
                return true;
            }
        }

        return false;
    }

    /** @return array{float,float,float,float} */
    private static function innerRadii(BoxFragment $fragment): array
    {
        $edges = $fragment->edges;

        return [
            self::radius($fragment, 'top-left', max($edges->borderTop, $edges->borderLeft)),
            self::radius($fragment, 'top-right', max($edges->borderTop, $edges->borderRight)),
            self::radius($fragment, 'bottom-right', max($edges->borderBottom, $edges->borderRight)),
            self::radius($fragment, 'bottom-left', max($edges->borderBottom, $edges->borderLeft)),
        ];
    }

    private static function radius(BoxFragment $fragment, string $corner, float $border): float
    {
        $value = $fragment->box->style["border-$corner-radius"] ?? null;
        if ($value === null) {
            return 0.0;
        }
        $first = strtok((string) $value, ' ') ?: '0';
        $radius = StyleLength::resolve($first, $fragment->box->fontSize, min($fragment->width, $fragment->height)) ?? 0.0;

        return max(0.0, min($radius, $fragment->width / 2, $fragment->height / 2) - $border);
    }
}
