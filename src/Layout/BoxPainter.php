<?php

declare(strict_types=1);

namespace Phpromium\Layout;

use Phpromium\Css\Color;
use Phpromium\Dom\Node;
use Phpromium\Layout\Display\DisplayList;
use Phpromium\Layout\Display\RectangleItem;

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
        $background = new RectangleItem($box->x, $box->y, $box->width, 0, self::backgroundColor($node), $node);
        $this->display->add($background);

        return $background;
    }

    /** @return ?array{int,int,int,float} */
    private static function backgroundColor(Node $node): ?array
    {
        $isPainted = isset($node->style['background-color']) && self::isVisible($node) && !in_array($node->tag, self::CANVAS_TAGS, true);

        return $isPainted ? Color::parse($node->style['background-color']) : null;
    }

    public function addBorders(Node $node, BoxGeometry $box, float $height): void
    {
        $this->addBorder($node, 'top', $box->x, $box->y, $box->width, $box->borderTop);
        $this->addBorder($node, 'bottom', $box->x, $box->y + $height - $box->borderBottom, $box->width, $box->borderBottom);
        $this->addBorder($node, 'left', $box->x, $box->y, $box->borderLeft, $height);
        $this->addBorder($node, 'right', $box->x + $box->width - $box->borderRight, $box->y, $box->borderRight, $height);
    }

    private function addBorder(Node $node, string $side, float $x, float $y, float $width, float $height): void
    {
        if ($width <= 0 || $height <= 0) {
            return;
        }
        $color = Color::parse($node->style["border-$side-color"] ?? $node->style['color']);
        if ($color !== null) {
            $this->display->add(new RectangleItem($x, $y, $width, $height, $color, $node));
        }
    }
}
