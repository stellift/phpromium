<?php

declare(strict_types=1);

namespace Phpromium\Layout;

use Phpromium\Layout\Fragment\BoxFragment;

final class FieldsetLegend
{
    private function __construct(
        private readonly BoxFragment $fragment,
        private readonly float $x,
        private readonly float $y,
        private readonly float $borderTop,
        public readonly BoxEdges $edges,
    ) {}

    public static function place(Box $legend, BoxLayout $boxes, float $width, BoxEdges $edges): self
    {
        $available = max(0.0, $width - $edges->horizontal);
        $fragment = $boxes->layout($legend, new Constraints($available, shrinks: true));
        $marginLeft = $legend->margin('left', $available);
        $free = max(0.0, $available - $fragment->width - $marginLeft - $legend->margin('right', $available));
        $shift = $legend->hasAutoMargin('left') ? ($legend->hasAutoMargin('right') ? $free / 2 : $free) : 0.0;
        $y = max(0.0, $edges->borderTop - $fragment->height) / 2;

        return new self(
            $fragment,
            $edges->left + $marginLeft + $shift,
            $y,
            $edges->borderTop,
            $edges->withBorderTop(max($edges->borderTop, $y + $fragment->height + $legend->margin('bottom', $available))),
        );
    }

    public function attachTo(BoxFragment $fieldset): void
    {
        $legend = $this->fragment->moveTo($this->x, $this->y);
        $fieldset->legend = $legend;
        $fieldset->captionAbove = max(0.0, $legend->height - $this->borderTop) / 2;
        $fieldset->legendGrowth = $this->edges->borderTop - $this->borderTop;
        $fieldset->add($legend);
    }
}
