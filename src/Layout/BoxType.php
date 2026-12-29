<?php

declare(strict_types=1);

namespace Phpromium\Layout;

use Phpromium\Dom\Node;

final class BoxType
{
    private const REPLACED_TAGS = ['img', 'svg', 'input', 'select', 'textarea', 'progress', 'meter', ...self::FRAME_TAGS];
    private const FRAME_TAGS = ['iframe', 'canvas', 'video', 'embed'];

    public static function isReplaced(Node $node): bool
    {
        return in_array($node->tag, self::REPLACED_TAGS, true);
    }

    public static function isFrame(Node $node): bool
    {
        return in_array($node->tag, self::FRAME_TAGS, true);
    }

    public static function isOutOfFlow(Node $node): bool
    {
        return in_array($node->style['position'] ?? '', ['absolute', 'fixed'], true)
            || in_array($node->style['float'] ?? '', ['left', 'right'], true);
    }
}
