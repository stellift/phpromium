<?php

declare(strict_types=1);

namespace Phpromium\Layout\Table;

use Phpromium\Dom\Node;
use Phpromium\Layout\BoxGeometry;
use Phpromium\Layout\Fragment\BoxFragment;

final class CollapsedBorders
{
    private const SIDES = ['top', 'right', 'bottom', 'left'];

    /** @param array<string,string> $style */
    private function __construct(
        public readonly float $top,
        public readonly float $right,
        public readonly float $bottom,
        public readonly float $left,
        private readonly array $style,
    ) {}

    /** @param array<string,float> $widths */
    public static function ofTable(array $widths): self
    {
        return new self($widths['top'] / 2, $widths['right'] / 2, $widths['bottom'] / 2, $widths['left'] / 2, []);
    }

    /** @param array<string,CollapsedBorder> $borders */
    public static function ofCell(array $borders, bool $paintsRight, bool $paintsBottom): self
    {
        $painted = ['top' => true, 'right' => $paintsRight, 'bottom' => $paintsBottom, 'left' => true];
        $style = [];
        foreach ($borders as $side => $border) {
            if ($painted[$side] && $border->width > 0) {
                $style += ["border-$side-style" => $border->style, "border-$side-width" => $border->width . 'px', "border-$side-color" => $border->color];
            }
        }

        return new self($borders['top']->width / 2, $borders['right']->width / 2, $borders['bottom']->width / 2, $borders['left']->width / 2, $style);
    }

    public function decorate(Node $node): Node
    {
        $decorated = clone $node;
        foreach (self::SIDES as $side) {
            $decorated->style["border-$side-color"] = 'transparent';
        }
        $decorated->style = $this->style + $decorated->style;

        return $decorated;
    }

    public function height(BoxFragment $fragment): float
    {
        return $fragment->height + $this->top + $this->bottom;
    }

    public function geometry(BoxFragment $fragment): BoxGeometry
    {
        $width = $fragment->width + $this->left + $this->right;

        return new BoxGeometry(
            x: $fragment->pageX - $this->left,
            y: $fragment->pageY - $this->top,
            width: $width,
            outerWidth: $width,
            contentX: $fragment->pageX,
            contentY: $fragment->pageY,
            contentWidth: $fragment->width,
            verticalEdges: 2 * ($this->top + $this->bottom),
            borderTop: 2 * $this->top,
            borderRight: 2 * $this->right,
            borderBottom: 2 * $this->bottom,
            borderLeft: 2 * $this->left,
        );
    }
}
