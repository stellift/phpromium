<?php

declare(strict_types=1);

namespace Phpromium\Layout\Inline;

use Phpromium\Layout\Box;
use Phpromium\Layout\BoxEdges;
use Phpromium\Layout\Fragment\BoxFragment;
use Phpromium\Layout\Fragment\Fragment;
use Phpromium\Layout\Fragment\OutOfFlowFragment;
use Phpromium\Layout\Fragment\TextFragment;

final class InlineState
{
    /** @var list<Fragment> */
    public array $children = [];
    public ?TextFragment $lastText = null;

    public function __construct(
        public readonly Box $box,
        public readonly InlineMetrics $metrics,
        public readonly float $shift,
        public readonly float $x = 0.0,
        public readonly bool $isStart = false,
    ) {}

    public function addChild(Fragment $fragment): void
    {
        $this->children[] = $fragment;
        $this->lastText = null;
    }

    public function hasContent(): bool
    {
        return array_any($this->children, self::isVisible(...));
    }

    private static function isVisible(Fragment $fragment): bool
    {
        return !$fragment instanceof OutOfFlowFragment
            && !($fragment instanceof BoxFragment && $fragment->box->isInline && $fragment->width <= 0.0 && $fragment->children === []);
    }

    public function close(float $x, bool $isEnd): BoxFragment
    {
        $own = $this->box->edges(0);
        $edges = $this->isStart && $isEnd ? $own : new BoxEdges(
            $own->borderTop,
            $isEnd ? $own->borderRight : 0.0,
            $own->borderBottom,
            $this->isStart ? $own->borderLeft : 0.0,
            $own->paddingTop,
            $isEnd ? $own->paddingRight : 0.0,
            $own->paddingBottom,
            $this->isStart ? $own->paddingLeft : 0.0,
        );
        $metrics = $this->metrics;
        $fragment = new BoxFragment($this->box, max(0.0, $x + $edges->right - $this->x), $metrics->contentAscent + $metrics->contentDescent + $edges->vertical, $edges);
        $fragment->moveTo($this->x, $this->shift - $metrics->contentAscent - $edges->top);
        foreach ($this->children as $child) {
            $child->x -= $fragment->x;
            $child->y -= $fragment->y;
            $fragment->add($child);
        }

        return $fragment;
    }
}
