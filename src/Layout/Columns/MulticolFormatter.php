<?php

declare(strict_types=1);

namespace Phpromium\Layout\Columns;

use Phpromium\Css\InheritedProperties;
use Phpromium\Layout\Box;
use Phpromium\Layout\BoxEdges;
use Phpromium\Layout\Constraints;
use Phpromium\Layout\ContentSpace;
use Phpromium\Layout\Formatter;
use Phpromium\Layout\Fragment\BoxFragment;

final class MulticolFormatter extends Formatter
{
    private ColumnGrid $grid;
    private float $y = 0.0;
    private float $margin = 0.0;

    public function format(): float
    {
        $this->grid = ColumnGrid::fit($this->box, $this->space->width);
        $run = [];
        foreach ($this->context->tree->children($this->box) as $child) {
            if (self::spans($child)) {
                $this->placeColumns($run, true);
                $this->placeSpanner($child);
                $run = [];
            } else {
                $run[] = $child;
            }
        }
        $this->placeColumns($run, false);

        return $this->y + $this->margin;
    }

    private static function spans(Box $box): bool
    {
        return ($box->style['column-span'] ?? 'none') === 'all' && !$box->isInlineLevel && !$box->isFloating && !$box->isAbsolute;
    }

    private function placeSpanner(Box $box): void
    {
        $width = $this->space->width;
        $this->y += max($this->margin, $box->margin('top', $width));
        $fragment = $this->boxes->layout($box, new Constraints($width, $this->space->percentageHeight));
        $free = max(0.0, $width - $fragment->width - $box->margin('left', $width) - $box->margin('right', $width));
        $shift = $box->hasAutoMargin('left') ? ($box->hasAutoMargin('right') ? $free / 2 : $free) : 0.0;
        $this->fragment->add($fragment->moveTo($this->x + $box->margin('left', $width) + $shift, $this->top + $this->y));
        $this->y += $fragment->height;
        $this->margin = $box->margin('bottom', $width);
    }

    /** @param list<Box> $boxes */
    private function placeColumns(array $boxes, bool $isBeforeSpanner): void
    {
        if ($boxes === []) {
            return;
        }
        $this->y += $this->margin;
        $this->margin = 0.0;
        $flow = $this->layoutFlow($boxes);
        $limit = $this->remainingHeight();
        $pieces = new FlowPieces($limit);
        $breaker = new ColumnBreaker($pieces->of($flow), $flow->height);
        $isFilled = !$isBeforeSpanner && ($this->box->style['column-fill'] ?? 'balance') === 'auto';
        $height = min($limit, $isFilled ? $breaker->contentHeight() : $breaker->balance($this->grid->count));
        $columns = $breaker->fill($height);
        $slices = (new FlowSlicer($columns, $height, $pieces))->slice($flow);
        foreach ($slices as $column => $children) {
            foreach ($children as $child) {
                $this->fragment->add($child->moveTo($this->x + $this->grid->offset($column) + $child->x, $this->top + $this->y + $child->y));
            }
        }
        $this->noteRules(count($columns), $height);
        $this->fragment->noteBaselines(
            $flow->firstBaseline === null ? null : $this->top + $this->y + $flow->firstBaseline,
            $flow->lastBaseline === null ? null : $this->top + $this->y + min($height, $flow->lastBaseline),
        );
        $this->y += $height;
    }

    private function remainingHeight(): float
    {
        return max(0.0, ($this->space->height ?? $this->space->maxHeight) - $this->y);
    }

    /** @param list<Box> $boxes */
    private function layoutFlow(array $boxes): BoxFragment
    {
        $container = new Box($this->box->node, InheritedProperties::select($this->box->style) + ['display' => 'flow-root'], 'flow-root', owner: $this->box);
        $container->children = $boxes;
        $container->hasInlineChildren = $this->box->hasInlineChildren;
        $flow = new BoxFragment($container, $this->grid->width, 0.0, BoxEdges::none());
        $space = new ContentSpace($this->grid->width, null, 0.0, INF, $this->space->percentageHeight);
        $wasInColumns = $this->context->isInColumns;
        $this->context->isInColumns = true;
        $flow->height = $this->boxes->formatIsolated($flow, $space);
        $this->context->isInColumns = $wasInColumns;

        return $flow;
    }

    private function noteRules(int $columns, float $height): void
    {
        for ($column = 1; $column < $columns; $column++) {
            $this->fragment->columnRules[] = [$this->x + $this->grid->offset($column) - $this->grid->gap / 2, $this->top + $this->y, $height];
        }
    }
}
