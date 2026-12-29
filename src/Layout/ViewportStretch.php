<?php

declare(strict_types=1);

namespace Phpromium\Layout;

use Phpromium\Layout\Fragment\BoxFragment;

final class ViewportStretch
{
    public static function apply(BoxFragment $html, float $viewportWidth, float $viewportHeight): void
    {
        $box = $html->box;
        if (self::hasOwnHeight($box)) {
            return;
        }
        $html->height = max($html->height, $viewportHeight - $box->margin('top', $viewportWidth) - $box->margin('bottom', $viewportWidth));
        $body = array_find($html->children, static fn(object $child) => $child instanceof BoxFragment && $child->box->node->tag === 'body');
        if ($body === null || $body->box->isAbsolute || $body->box->isFloating || self::hasOwnHeight($body->box)) {
            return;
        }
        $available = $html->height - $html->edges->bottom - $body->y - $body->marginAfter->value();
        $limit = $body->box->borderBoxLength('max-height', $html->height, $body->edges->vertical) ?? INF;
        $body->height = max($body->height, min($available, $limit));
    }

    private static function hasOwnHeight(Box $box): bool
    {
        return ($box->style['height'] ?? 'auto') !== 'auto';
    }
}
