<?php

declare(strict_types=1);

namespace Phpromium\Layout;

use Phpromium\Layout\Fragment\BoxFragment;
use Phpromium\Layout\Fragment\OutOfFlowFragment;

abstract class Formatter
{
    private const TOLERANCE = 0.5;

    protected readonly Box $box;
    protected readonly float $x;
    protected readonly float $top;

    public function __construct(
        protected readonly LayoutContext $context,
        protected readonly BoxLayout $boxes,
        protected readonly BoxFragment $fragment,
        protected readonly ContentSpace $space,
    ) {
        $this->box = $fragment->box;
        $this->x = $fragment->edges->left;
        $this->top = $fragment->edges->top;
    }

    abstract public function format(): float;

    protected function addOutOfFlow(Box $box, float $x, float $y): void
    {
        $this->fragment->add((new OutOfFlowFragment($box))->moveTo($x, $y));
    }

    protected function placeFloating(Box $box, float $y): void
    {
        $width = $this->space->width;
        $fragment = $this->boxes->layout($box, new Constraints($width, $this->space->percentageHeight, shrinks: true));
        $marginLeft = $box->margin('left', $width);
        $marginTop = $box->margin('top', $width);
        $outerWidth = $fragment->width + $marginLeft + $box->margin('right', $width);
        $outerHeight = $fragment->height + $marginTop + $box->margin('bottom', $width);
        $floats = $this->context->floats;
        $originX = $this->context->originX;
        $originY = $this->context->originY;
        $y = $floats->clear($box, max($y + $originY, $floats->lastTop()));
        [$left, $right] = $floats->freeRange($y, max(1, $outerHeight), $originX + $this->x, $width);
        while ($right - $left < $outerWidth - self::TOLERANCE && ($next = $floats->nextBottom($y)) !== null) {
            $y = $next;
            [$left, $right] = $floats->freeRange($y, max(1, $outerHeight), $originX + $this->x, $width);
        }
        $side = $box->style['float'];
        $left = $side === 'left' ? $left : $right - $outerWidth;
        $floats->add(new FloatingBox($side, $left, $left + $outerWidth, $y, $y + $outerHeight));
        $this->fragment->add($fragment->moveTo($left - $originX + $marginLeft, $y - $originY + $marginTop));
    }
}
