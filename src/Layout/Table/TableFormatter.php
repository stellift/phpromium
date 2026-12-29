<?php

declare(strict_types=1);

namespace Phpromium\Layout\Table;

use Phpromium\Css\Color;
use Phpromium\Dom\Node;
use Phpromium\Layout\BoxMetrics;
use Phpromium\Layout\Display\RectangleItem;
use Phpromium\Layout\Formatter;
use Phpromium\Layout\PlacedItem;

final class TableFormatter extends Formatter
{
    private TableGrid $grid;
    /** @var list<float> */
    private array $positions;
    /** @var array<int,list<PlacedItem>> */
    private array $spanningCells = [];

    public function format(): float
    {
        $top = $this->y;
        $this->grid = new TableGrid($this->context->intrinsic, $this->container, $this->width);
        foreach ($this->grid->captions as $caption) {
            $this->y += $this->boxes->place($caption, $this->x, $this->y, $this->width)->height;
        }
        if ($this->grid->columnCount() === 0) {
            return $this->y - $top;
        }
        $this->positions = $this->grid->columnPositions($this->x);
        $this->y += $this->grid->spacing;
        foreach ($this->grid->rows as $index => $row) {
            $this->y += $this->placeRow($row, $index) + $this->grid->spacing;
        }

        return $this->y - $top;
    }

    private function placeRow(Node $row, int $rowIndex): float
    {
        $background = $this->addRowBackground($row);
        $this->context->recordAnchor($row, $this->y);
        $height = BoxMetrics::lengthOrZero($row, 'height');
        $placedCells = [];
        foreach ($this->grid->cells[$rowIndex] ?? [] as $cell) {
            $placed = $this->placeCell($cell);
            if ($cell->rowSpan === 1) {
                $height = max($height, $placed->height);
                $placedCells[] = $placed;
            } else {
                $this->spanningCells[$rowIndex + $cell->rowSpan - 1][] = $placed;
            }
        }
        $height = $this->finishSpanningCells($rowIndex, $height);
        foreach ($placedCells as $placed) {
            $this->alignCell($placed, $row, $height);
        }

        return $background->height = $height;
    }

    private function addRowBackground(Node $row): RectangleItem
    {
        $spacing = $this->grid->spacing;
        $width = $this->positions[$this->grid->columnCount()] - $this->x - 2 * $spacing;
        $color = isset($row->style['background-color']) ? Color::parse($row->style['background-color']) : null;
        $background = new RectangleItem($this->x + $spacing, $this->y, $width, 0, $color, $row);
        $this->context->display->add($background);

        return $background;
    }

    private function placeCell(TableCell $cell): PlacedItem
    {
        $left = $this->positions[$cell->column];
        $width = $this->positions[$cell->column + $cell->columnSpan] - $left - $this->grid->spacing;

        return $this->placeItem($cell->node, $left, $this->y, $width, $width);
    }

    private function finishSpanningCells(int $rowIndex, float $height): float
    {
        $endingCells = $this->spanningCells[$rowIndex] ?? [];
        foreach ($endingCells as $placed) {
            $height = max($height, $placed->height - ($this->y - $placed->top));
        }
        foreach ($endingCells as $placed) {
            $placed->background->height = $this->y + $height - $placed->top;
        }

        return $height;
    }

    private function alignCell(PlacedItem $placed, Node $row, float $rowHeight): void
    {
        $placed->background->height = $rowHeight;
        $alignment = $placed->node->style['vertical-align'] ?? $placed->node->attribute('valign') ?? $row->attribute('valign') ?? 'middle';
        $offset = match ($alignment) {
            'middle' => ($rowHeight - $placed->height) / 2,
            'bottom' => $rowHeight - $placed->height,
            default => 0,
        };
        $this->context->display->shift($placed->start + 1, 0, $offset, $placed->end);
    }
}
