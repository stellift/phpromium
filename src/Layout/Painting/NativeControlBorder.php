<?php

declare(strict_types=1);

namespace Phpromium\Layout\Painting;

use Phpromium\Dom\FormControl;
use Phpromium\Dom\Node;
use Phpromium\Layout\Box;
use Phpromium\Layout\BoxGeometry;

final class NativeControlBorder
{
    private const CONTROLS = ['input' => true, 'button' => true];
    private const BEVELS = ['inset' => true, 'outset' => true];
    private const RADIUS = '2px';

    public static function appliesTo(Box $box): bool
    {
        return isset(self::CONTROLS[$box->node->tag]) && isset(self::BEVELS[$box->style['border-top-style'] ?? '']) && !isset($box->style['border-top-left-radius']);
    }

    public static function decorate(Node $control): Node
    {
        $decorated = clone $control;
        $radius = FormControl::type($control) === 'radio' ? '50%' : self::RADIUS;
        foreach (['top', 'right', 'bottom', 'left'] as $side) {
            $decorated->style["border-$side-style"] = 'solid';
        }
        foreach (['top-left', 'top-right', 'bottom-right', 'bottom-left'] as $corner) {
            $decorated->style["border-$corner-radius"] = $radius;
        }

        return $decorated;
    }

    public static function geometry(BoxGeometry $box): BoxGeometry
    {
        return new BoxGeometry(
            x: $box->x,
            y: $box->y,
            width: $box->width,
            outerWidth: $box->outerWidth,
            contentX: $box->contentX,
            contentY: $box->contentY,
            contentWidth: $box->contentWidth,
            verticalEdges: $box->verticalEdges,
            borderTop: 1.0,
            borderRight: 1.0,
            borderBottom: 1.0,
            borderLeft: 1.0,
        );
    }
}
