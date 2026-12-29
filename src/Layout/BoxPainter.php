<?php

declare(strict_types=1);

namespace Phpromium\Layout;

use Phpromium\Css\Color;
use Phpromium\Css\Length;
use Phpromium\Dom\Node;
use Phpromium\Layout\Display\BorderItem;
use Phpromium\Layout\Display\BoxItem;
use Phpromium\Layout\Display\DisplayList;
use Phpromium\Layout\Display\RectangleItem;
use Phpromium\Paint\Style\BorderEdge;
use Phpromium\Paint\Style\BoxBorders;
use Phpromium\Paint\Style\BoxDecoration;
use Phpromium\Paint\Style\CornerRadii;

final class BoxPainter
{
    private const CANVAS_TAGS = ['body', 'html'];

    public function __construct(private readonly DisplayList $display) {}

    public static function isVisible(Node $node): bool
    {
        return $node->style['visibility'] === 'visible' && (float) ($node->style['opacity'] ?? 1) > 0;
    }

    public function addBackground(Node $node, BoxGeometry $box): RectangleItem
    {
        $color = self::backgroundColor($node);
        $decoration = self::isPainted($node) ? BoxDecoration::fromStyle($node->style, $box) : null;
        $background = $decoration === null
            ? new RectangleItem($box->x, $box->y, $box->width, 0, $color, $node)
            : new BoxItem($box->x, $box->y, $box->width, 0, $color, $node, $decoration);
        $this->display->add($background);

        return $background;
    }

    /** @return ?array{int,int,int,float} */
    private static function backgroundColor(Node $node): ?array
    {
        return isset($node->style['background-color']) && self::isPainted($node) ? Color::parse($node->style['background-color']) : null;
    }

    private static function isPainted(Node $node): bool
    {
        return self::isVisible($node) && !in_array($node->tag, self::CANVAS_TAGS, true);
    }

    public function addBorders(Node $node, BoxGeometry $box, float $height): void
    {
        $borders = BoxBorders::fromStyle($node->style, $box);
        if ($borders !== null) {
            $this->display->add(new BorderItem($box->x, $box->y, $box->width, $height, $node, $borders));
        }
        $outline = isset($node->style['outline-style']) ? BorderEdge::outline($node->style) : null;
        if ($outline !== null) {
            $offset = Length::resolve($node->style['outline-offset'] ?? '0', $node->style['font-size'], 0) ?? 0.0;
            $borders = BoxBorders::uniform($outline, CornerRadii::fromStyle($node->style));
            $this->display->add(new BorderItem($box->x, $box->y, $box->width, $height, $node, $borders, $offset + $outline->width));
        }
    }
}
