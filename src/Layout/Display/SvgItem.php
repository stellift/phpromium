<?php

declare(strict_types=1);

namespace Phpromium\Layout\Display;

use Phpromium\Dom\Node;
use Phpromium\Graphics\Canvas;
use Phpromium\Svg\Drawing;
use Phpromium\Svg\SchemeStyles;

final class SvgItem extends DisplayItem
{
    private ?Drawing $drawing = null;
    private string $scheme = '';

    public function __construct(float $x, float $y, float $width, float $height, Node $node, private readonly Node $svg)
    {
        parent::__construct($x, $y, $width, $height, $node);
    }

    public function paint(Canvas $canvas, float $offset): void
    {
        $scheme = SchemeStyles::adapt($this->svg, $this->node->style['color-scheme'] ?? 'normal');
        if ($this->drawing === null || $scheme !== $this->scheme) {
            $this->drawing = Drawing::compile($this->svg, $this->width, $this->height);
            $this->scheme = $scheme;
        }
        $this->drawing->paint($canvas, round($this->x), round($this->y + $offset));
    }
}
