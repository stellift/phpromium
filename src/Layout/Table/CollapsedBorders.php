<?php

declare(strict_types=1);

namespace Phpromium\Layout\Table;

use Phpromium\Dom\Node;
use Phpromium\Layout\BoxGeometry;
use Phpromium\Layout\Fragment\BoxFragment;

final class CollapsedBorders
{
    private const SIDES = ['top', 'right', 'bottom', 'left'];

    /** @param array<string,CollapsedBorder> $painted */
    private function __construct(
        public readonly float $top,
        public readonly float $right,
        public readonly float $bottom,
        public readonly float $left,
        private readonly array $painted,
    ) {}

    /** @param array<string,float> $widths */
    public static function ofTable(array $widths): self
    {
        return new self($widths['top'] / 2, $widths['right'] / 2, $widths['bottom'] / 2, $widths['left'] / 2, []);
    }

    /** @param array<string,CollapsedBorder> $borders */
    public static function ofCell(array $borders, bool $paintsRight, bool $paintsBottom): self
    {
        $isPainted = ['top' => true, 'right' => $paintsRight, 'bottom' => $paintsBottom, 'left' => true];
        $painted = array_filter($borders, static fn(CollapsedBorder $border, string $side) => $isPainted[$side] && $border->width > 0, ARRAY_FILTER_USE_BOTH);

        return new self($borders['top']->width / 2, $borders['right']->width / 2, $borders['bottom']->width / 2, $borders['left']->width / 2, $painted);
    }

    public function decorate(Node $node): Node
    {
        $decorated = clone $node;
        foreach (self::SIDES as $side) {
            $border = $this->painted[$side] ?? null;
            $decorated->style["border-$side-color"] = $border?->color() ?? 'transparent';
            if ($border !== null) {
                $decorated->style["border-$side-style"] = $border->style;
                $decorated->style["border-$side-width"] = "{$border->width}px";
            }
        }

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
