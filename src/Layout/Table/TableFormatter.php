<?php

declare(strict_types=1);

namespace Phpromium\Layout\Table;

use Phpromium\Layout\Box;
use Phpromium\Layout\BoxEdges;
use Phpromium\Layout\Constraints;
use Phpromium\Layout\Formatter;
use Phpromium\Layout\Fragment\BoxFragment;

final class TableFormatter extends Formatter
{
    private TableGrid $grid;
    /** @var list<float> */
    private array $positions;
    /** @var array<int,float> */
    private array $heights = [];
    /** @var array<int,array<int,BoxFragment>> */
    private array $cells = [];

    public function format(): float
    {
        $this->grid = new TableGrid($this->context->intrinsic, $this->context->tree, $this->box, $this->space->width);
        $y = $this->placeCaptions();
        foreach ($this->context->tree->children($this->box) as $child) {
            if ($child->isAbsolute) {
                $this->addOutOfFlow($child, $this->x, $this->top);
            }
        }
        if ($this->grid->columnCount() === 0) {
            return $y;
        }
        $this->positions = $this->grid->columnPositions(0.0);
        foreach (array_keys($this->grid->rows) as $index) {
            $this->measureRow($index);
        }
        $this->growForSpanningCells();
        $this->distributeExtraHeight($y);
        $y += $this->grid->spacing;
        foreach (array_keys($this->grid->rows) as $index) {
            $this->placeRow($index, $y);
            $y += $this->heights[$index] + $this->grid->spacing;
        }

        return $y;
    }

    private function placeCaptions(): float
    {
        $y = 0.0;
        foreach ($this->grid->captions as $caption) {
            $fragment = $this->boxes->layout($caption, new Constraints($this->space->width));
            $this->fragment->add($fragment->moveTo($this->x, $this->top + $y));
            $y += $fragment->height;
        }

        return $y;
    }

    private function measureRow(int $index): void
    {
        $height = $this->grid->rowBoxes[$index]?->length('height', null) ?? 0.0;
        foreach ($this->grid->cells[$index] ?? [] as $cell) {
            $width = $this->positions[$cell->column + $cell->columnSpan] - $this->positions[$cell->column] - $this->grid->spacing;
            $fragment = $this->boxes->layout($cell->box, new Constraints($width, null, $width));
            $this->cells[$index][] = $fragment;
            if ($cell->rowSpan === 1) {
                $height = max($height, $fragment->height);
            }
        }
        $this->heights[$index] = $height;
    }

    private function growForSpanningCells(): void
    {
        foreach ($this->grid->cells as $index => $cells) {
            foreach ($cells as $position => $cell) {
                $missing = $cell->rowSpan === 1 ? 0.0 : $this->cells[$index][$position]->height - $this->spannedHeight($index, $cell->rowSpan);
                if ($missing > 0) {
                    $this->heights[$index + $cell->rowSpan - 1] += $missing;
                }
            }
        }
    }

    private function spannedHeight(int $row, int $span): float
    {
        return array_sum(array_slice($this->heights, $row, $span)) + $this->grid->spacing * ($span - 1);
    }

    private function distributeExtraHeight(float $captionHeight): void
    {
        $count = count($this->heights);
        $wanted = max($this->space->height ?? 0.0, $this->space->minHeight);
        $extra = $wanted - $captionHeight - array_sum($this->heights) - $this->grid->spacing * ($count + 1);
        if ($extra <= 0) {
            return;
        }
        foreach ($this->heights as $index => $height) {
            $this->heights[$index] = $height + $extra / $count;
        }
    }

    private function placeRow(int $index, float $y): void
    {
        $spacing = $this->grid->spacing;
        $left = $this->x + $spacing;
        $row = $this->grid->rowBoxes[$index];
        $container = $this->fragment;
        $originX = $this->x;
        $originY = $this->top + $y;
        if ($row !== null) {
            $width = $this->positions[$this->grid->columnCount()] - 2 * $spacing;
            $container = new BoxFragment($row, $width, $this->heights[$index], BoxEdges::none());
            $container->moveTo($left, $originY);
            $originX = -$spacing;
            $originY = 0.0;
        }
        foreach ($this->grid->cells[$index] ?? [] as $position => $cell) {
            $height = $this->spannedHeight($index, $cell->rowSpan);
            $fragment = $this->finishCell($this->cells[$index][$position], $cell->box, $row, $height);
            $container->add($fragment->moveTo($originX + $this->positions[$cell->column], $originY));
            $this->fragment->noteBaselines($fragment->firstBaseline === null ? null : $this->top + $y + $fragment->firstBaseline, null);
        }
        if ($row !== null) {
            $this->fragment->add($container);
        }
    }

    private function finishCell(BoxFragment $measured, Box $cell, ?Box $row, float $height): BoxFragment
    {
        $fragment = $measured->withHeight($height);
        $alignment = $cell->style['vertical-align'] ?? $cell->node->attribute('valign') ?? $row?->node->attribute('valign')
            ?? ($cell->node->tag === 'td' || $cell->node->tag === 'th' ? 'middle' : 'top');
        $free = max(0.0, $height - max($measured->height, 0.0));
        $fragment->shiftContents(match ($alignment) {
            'middle' => $free / 2,
            'bottom' => $free,
            default => 0.0,
        });

        return $fragment;
    }
}
