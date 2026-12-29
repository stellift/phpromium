<?php

declare(strict_types=1);

namespace Phpromium\Layout\Painting;

use Phpromium\Layout\Box;

final class StackingStyle
{
    private const GROUPING = ['transform', 'translate', 'scale', 'rotate', 'perspective', ...self::INLINE_GROUPING];
    private const INLINE_GROUPING = ['filter', 'backdrop-filter', 'clip-path', 'mask', 'mask-image'];

    public static function level(Box $box): int
    {
        $index = $box->style['z-index'] ?? 'auto';

        return is_numeric($index) && self::usesIndex($box) ? (int) $index : 0;
    }

    private static function usesIndex(Box $box): bool
    {
        return $box->isPositioned() || $box->isItem;
    }

    public static function isLayered(Box $box): bool
    {
        return $box->isPositioned() || self::createsContext($box);
    }

    public static function createsContext(Box $box): bool
    {
        $style = $box->style;
        if ($box->isAnonymous && !$box->isPositioned()) {
            return false;
        }
        if ($box->position === 'fixed' || $box->position === 'sticky' || (is_numeric($style['z-index'] ?? 'auto') && self::usesIndex($box))) {
            return true;
        }
        foreach ($box->isInline ? self::INLINE_GROUPING : self::GROUPING as $property) {
            if (isset($style[$property]) && $style[$property] !== 'none') {
                return true;
            }
        }

        return (float) ($style['opacity'] ?? 1) < 1
            || ($style['isolation'] ?? '') === 'isolate'
            || ($style['mix-blend-mode'] ?? 'normal') !== 'normal'
            || (isset($style['contain']) && preg_match('/layout|paint|content|strict/', $style['contain']) === 1)
            || (isset($style['will-change']) && preg_match('/transform|opacity|filter/', $style['will-change']) === 1);
    }

    public static function isClippedAway(Box $box): bool
    {
        $style = $box->style;

        return ($box->isAbsolute && isset($style['clip']) && preg_match('/rect\(\s*([\d.]+)(?:px)?[\s,]+(?:\1)(?:px)?[\s,]+(?:\1)(?:px)?[\s,]+(?:\1)(?:px)?\s*\)/', $style['clip']) === 1)
            || (isset($style['clip-path']) && preg_match('/inset\(\s*(?:50|100)%\s*\)|circle\(\s*0(?:px|%)?\s*[\)a]/', $style['clip-path']) === 1);
    }
}
