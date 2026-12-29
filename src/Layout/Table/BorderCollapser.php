<?php

declare(strict_types=1);

namespace Phpromium\Layout\Table;

use Phpromium\Layout\Box;
use Phpromium\Layout\BoxTree;

final class BorderCollapser
{
    private function __construct(private readonly Box $table, private readonly TableStructure $structure) {}

    public static function resolve(Box $table): void
    {
        $collapser = new self($table, new TableStructure(new BoxTree(), $table));
        $collapser->collapse();
    }

    private function collapse(): void
    {
        $outer = ['top' => 0.0, 'right' => 0.0, 'bottom' => 0.0, 'left' => 0.0];
        $lastRow = count($this->structure->rowBoxes) - 1;
        foreach ($this->structure->cells as $row => $cells) {
            foreach ($cells as $cell) {
                $isOuter = [
                    'top' => $row === 0,
                    'right' => $cell->column + $cell->columnSpan >= $this->structure->columnCount,
                    'bottom' => $row + $cell->rowSpan > $lastRow,
                    'left' => $cell->column === 0,
                ];
                $borders = [
                    'top' => $this->horizontal($cell, $row, 'top', 'bottom', $row - 1, $isOuter['top']),
                    'right' => $this->vertical($cell, $row, 'right', 'left', $cell->column + $cell->columnSpan, $isOuter['right']),
                    'bottom' => $this->horizontal($cell, $row + $cell->rowSpan - 1, 'bottom', 'top', $row + $cell->rowSpan, $isOuter['bottom']),
                    'left' => $this->vertical($cell, $row, 'left', 'right', $cell->column - 1, $isOuter['left']),
                ];
                $cell->box->collapsedBorders = CollapsedBorders::ofCell($borders, $isOuter['right'], $isOuter['bottom']);
                foreach (array_filter($isOuter) as $side => $_) {
                    $outer[$side] = max($outer[$side], $borders[$side]->width);
                }
            }
        }
        $this->table->collapsedBorders = CollapsedBorders::ofTable($outer);
    }

    private function horizontal(TableCell $cell, int $row, string $side, string $opposite, int $adjacentRow, bool $isOuter): CollapsedBorder
    {
        $isLeading = $side === 'top';
        $border = CollapsedBorder::none()->against($isLeading ? null : $cell->box, $side);
        $previous = null;
        for ($column = $cell->column; $column < $cell->column + $cell->columnSpan; $column++) {
            $neighbour = $this->structure->slots[$adjacentRow][$column] ?? null;
            if ($neighbour !== null && $neighbour !== $previous) {
                $border = $border->against($neighbour->box, $opposite);
                $previous = $neighbour;
            }
        }
        $border = $border->against($isLeading ? $cell->box : null, $side);
        $border = $border->against($this->structure->rowBoxes[$row], $side)->against($this->structure->rowBoxes[$adjacentRow] ?? null, $opposite);
        $group = $this->structure->groups[$row];
        $adjacentGroup = $this->structure->groups[$adjacentRow] ?? null;
        if ($group !== $adjacentGroup) {
            $border = $border->against($group, $side)->against($adjacentGroup, $opposite);
        }

        return $isOuter ? $border->against($this->table, $side) : $border;
    }

    private function vertical(TableCell $cell, int $row, string $side, string $opposite, int $adjacentColumn, bool $isOuter): CollapsedBorder
    {
        $isLeading = $side === 'left';
        $border = CollapsedBorder::none()->against($isLeading ? null : $cell->box, $side);
        $previous = null;
        for ($line = $row; $line < $row + $cell->rowSpan; $line++) {
            $neighbour = $this->structure->slots[$line][$adjacentColumn] ?? null;
            if ($neighbour !== null && $neighbour !== $previous) {
                $border = $border->against($neighbour->box, $opposite);
                $previous = $neighbour;
            }
        }

        $border = $border->against($isLeading ? $cell->box : null, $side);

        return $isOuter ? $border->against($this->structure->rowBoxes[$row], $side)->against($this->structure->groups[$row], $side)->against($this->table, $side) : $border;
    }
}
