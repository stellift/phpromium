<?php

declare(strict_types=1);

namespace Phpromium\Layout\Markers;

use Phpromium\Css\Counters;
use Phpromium\Css\CssString;
use Phpromium\Dom\Node;
use Phpromium\Layout\Box;

final class ListMarker
{
    public static function isShown(Box $box): bool
    {
        return $box->display === 'list-item' && !$box->isAnonymous && ($box->style['list-style-type'] ?? 'none') !== 'none';
    }

    public static function isInside(Box $box): bool
    {
        return self::isShown($box) && ($box->style['list-style-position'] ?? 'outside') === 'inside';
    }

    public static function text(Node $item): string
    {
        $type = $item->style['list-style-type'];
        if ($type[0] === '"' || $type[0] === "'") {
            return CssString::unquote($type);
        }

        return Counters::represent(ListOrdinal::of($item), strtolower($type)) . '. ';
    }
}
