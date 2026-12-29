<?php

declare(strict_types=1);

namespace Phpromium\Layout;

final class MarginCollapser
{
    public static function before(Box $box, BoxTree $tree, float $containerWidth): CollapsedMargin
    {
        if ($box->marginBefore !== null) {
            return $box->marginBefore;
        }
        $margin = CollapsedMargin::of($box, 'top', $containerWidth);
        foreach (self::escapesTop($box, $tree, $containerWidth) ? $tree->children($box) : [] as $child) {
            if ($child->isAbsolute || $child->isFloating) {
                continue;
            }
            if (($child->style['clear'] ?? 'none') !== 'none') {
                break;
            }
            $before = self::before($child, $tree, $containerWidth);
            $margin->merge($box->dropsQuirkyMargins() ? $before->withoutQuirky() : $before);
            if (!self::isEmpty($child, $tree, $containerWidth)) {
                break;
            }
            $margin->addSide($child, 'bottom', $containerWidth);
        }

        return $box->marginBefore = $margin;
    }

    public static function escapesTop(Box $box, BoxTree $tree, float $containerWidth): bool
    {
        if ($box->isIsolated || $box->edges($containerWidth)->top > 0) {
            return false;
        }
        $tree->children($box);

        return !$box->hasInlineChildren;
    }

    public static function escapesBottom(Box $box, ContentSpace $space, BoxEdges $edges): bool
    {
        return !$box->isIsolated && $edges->bottom <= 0 && $space->height === null
            && ($box->node->tag !== 'details' || isset($box->node->attributes['open']));
    }

    private static function isEmpty(Box $box, BoxTree $tree, float $containerWidth): bool
    {
        if ($box->isIsolated || $box->edges($containerWidth)->vertical > 0
            || ($box->length('height', null) ?? 0.0) > 0 || ($box->length('min-height', null) ?? 0.0) > 0 || isset($box->style['aspect-ratio'])) {
            return false;
        }
        foreach ($tree->children($box) as $child) {
            if (!$child->isAbsolute && !$child->isFloating && ($child->isInlineLevel || !self::isEmpty($child, $tree, $containerWidth))) {
                return false;
            }
        }

        return true;
    }
}
