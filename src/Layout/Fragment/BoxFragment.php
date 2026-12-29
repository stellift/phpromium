<?php

declare(strict_types=1);

namespace Phpromium\Layout\Fragment;

use Phpromium\Layout\Box;
use Phpromium\Layout\BoxEdges;
use Phpromium\Layout\BoxGeometry;
use Phpromium\Layout\CollapsedMargin;
use Phpromium\Layout\Grid\GridAreaLocator;

final class BoxFragment extends Fragment
{
    /** @var list<Fragment> */
    public array $children = [];
    /** @var array<int,OutOfFlowFragment> by the position of the child that took its place */
    public array $placeholders = [];
    /** @var list<array{float,float}> top and bottom of each line, noted inside columns only */
    public array $lines = [];
    /** @var list<array{float,float,float}> center, top and height */
    public array $columnRules = [];
    public bool $isContinuation = false;
    public float $naturalHeight = 0.0;
    public ?float $firstBaseline = null;
    public ?float $lastBaseline = null;
    public bool $usesContainerHeight = false;
    public bool $usesOwnHeight = false;
    public bool $hasRelativeHeights = false;
    public bool $hasDefiniteHeight = false;
    public bool $hasOutOfFlow = false;
    public float $captionAbove = 0.0;
    public float $captionBelow = 0.0;
    public ?BoxFragment $legend = null;
    public float $legendGrowth = 0.0;
    public CollapsedMargin $marginAfter;
    public ?GridAreaLocator $gridAreas = null;
    public float $overflowLeft = 0.0;
    public float $overflowTop = 0.0;
    public float $overflowRight = 0.0;
    public float $overflowBottom = 0.0;

    public function __construct(Box $box, float $width, float $height, public readonly BoxEdges $edges)
    {
        parent::__construct($box, $width, $height);
        $this->marginAfter = new CollapsedMargin();
    }

    public function add(Fragment $child): void
    {
        $this->children[] = $child;
        if ($child instanceof OutOfFlowFragment || ($child instanceof self && $child->hasOutOfFlow)) {
            $this->hasOutOfFlow = true;
        }
    }

    public function restorePlaceholders(): void
    {
        foreach ($this->hasOutOfFlow || $this->placeholders !== [] ? $this->children : [] as $child) {
            $child instanceof self && $child->restorePlaceholders();
        }
        $this->children = array_replace($this->children, $this->placeholders);
        $this->placeholders = [];
    }

    public function withHeight(float $height): self
    {
        $copy = clone $this;
        $copy->height = $height;

        return $copy;
    }

    public function noteBaselines(?float $first, ?float $last): void
    {
        $this->firstBaseline ??= $first;
        $this->lastBaseline = $last ?? $this->lastBaseline;
    }

    public function shiftContents(float $dy): void
    {
        foreach ($this->children as $index => $child) {
            $moved = clone $child;
            $moved->y += $dy;
            $this->children[$index] = $moved;
        }
        $this->firstBaseline = $this->firstBaseline === null ? null : $this->firstBaseline + $dy;
        $this->lastBaseline = $this->lastBaseline === null ? null : $this->lastBaseline + $dy;
    }

    public function scrollableWidth(): float
    {
        return max($this->width - $this->edges->borderLeft - $this->edges->borderRight, $this->overflowRight - $this->edges->borderLeft);
    }

    public function scrollableHeight(): float
    {
        $borders = $this->edges->borderTop + $this->edges->borderBottom;

        return max(max($this->height, $this->naturalHeight) - $borders, $this->overflowBottom - $this->edges->borderTop);
    }

    public function visibleWidth(): float
    {
        return max(0.0, $this->width - $this->edges->borderLeft - $this->edges->borderRight);
    }

    public function visibleHeight(): float
    {
        return max(0.0, $this->height - $this->edges->borderTop - $this->edges->borderBottom);
    }

    public function decoratedHeight(): float
    {
        return $this->height - $this->captionAbove - $this->captionBelow;
    }

    public function geometry(): BoxGeometry
    {
        $edges = $this->edges;

        return new BoxGeometry(
            x: $this->pageX,
            y: $this->pageY + $this->captionAbove,
            width: $this->width,
            outerWidth: $this->width,
            contentX: $this->pageX + $edges->left,
            contentY: $this->pageY + ($this->legend === null ? $this->captionAbove : 0.0) + $edges->top,
            contentWidth: max(0, $this->width - $edges->horizontal),
            verticalEdges: $edges->vertical - $this->legendGrowth,
            borderTop: $edges->borderTop - $this->legendGrowth,
            borderRight: $edges->borderRight,
            borderBottom: $edges->borderBottom,
            borderLeft: $edges->borderLeft,
        );
    }
}
