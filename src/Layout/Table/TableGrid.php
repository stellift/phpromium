<?php

declare(strict_types=1);

namespace Phpromium\Layout\Table;

use Phpromium\Layout\Box;
use Phpromium\Layout\BoxTree;
use Phpromium\Layout\IntrinsicSizer;

final class TableGrid
{
    private const MAX_COLUMN_SPAN = 100;

    /** @var list<list<Box>> */
    public private(set) array $rows = [];
    /** @var list<Box> */
    public private(set) array $captions = [];
    /** @var list<?Box> */
    public private(set) array $rowBoxes = [];
    /** @var array<int,list<TableCell>> */
    public private(set) array $cells = [];
    /** @var array<int,float> */
    public private(set) array $minimums = [];
    /** @var array<int,float> */
    public private(set) array $maximums = [];
    public readonly float $spacing;
    /** @var array<int,array<int,true>> */
    private array $occupied = [];
    /** @var list<array{TableCell,float,float}> */
    private array $spanningWidths = [];
    private int $columnCount = 0;

    public function __construct(private readonly IntrinsicSizer $intrinsic, private readonly BoxTree $tree, Box $table, private readonly float $width)
    {
        $this->spacing = $table->style['border-collapse'] === 'collapse' ? 0 : $table->length('border-spacing', 0) ?? 0.0;
        $this->collectRows($table);
        foreach ($this->rows as $index => $row) {
            $this->addRow($row, $index);
        }
        for ($column = 0; $column < $this->columnCount; $column++) {
            $this->minimums[$column] ??= 0;
            $this->maximums[$column] ??= 0;
        }
        foreach ($this->spanningWidths as [$cell, $minimum, $maximum]) {
            $this->widenColumns($this->minimums, $cell, $minimum);
            $this->widenColumns($this->maximums, $cell, $maximum);
        }
    }

    public function columnCount(): int
    {
        return $this->columnCount;
    }

    private function collectRows(Box $parent): void
    {
        $looseCells = [];
        foreach ($this->tree->children($parent) as $child) {
            if ($child->isAbsolute) {
                continue;
            }
            if ($child->node->tag === 'caption' || $child->display === 'table-row' || $child->display === 'table-row-group'
                || $child->display === 'table-header-group' || $child->display === 'table-footer-group') {
                $this->addLooseRow($looseCells);
                $this->collectPart($child);
            } elseif ($child->node->tag !== 'colgroup' && $child->node->tag !== 'col') {
                $looseCells[] = $child;
            }
        }
        $this->addLooseRow($looseCells);
    }

    private function collectPart(Box $part): void
    {
        if ($part->node->tag === 'caption') {
            $this->captions[] = $part;
        } elseif ($part->display === 'table-row') {
            $this->rows[] = $this->tree->children($part);
            $this->rowBoxes[] = $part;
        } else {
            $this->collectRows($part);
        }
    }

    /** @param list<Box> $cells */
    private function addLooseRow(array &$cells): void
    {
        if ($cells !== []) {
            $this->rows[] = $cells;
            $this->rowBoxes[] = null;
        }
        $cells = [];
    }

    /** @param list<Box> $cells */
    private function addRow(array $cells, int $rowIndex): void
    {
        $column = 0;
        foreach ($cells as $box) {
            if ($box->isAbsolute) {
                continue;
            }
            while (isset($this->occupied[$rowIndex][$column])) {
                $column++;
            }
            $cell = new TableCell(
                $box,
                $column,
                self::span($box, 'colspan', self::MAX_COLUMN_SPAN),
                self::span($box, 'rowspan', count($this->rows) - $rowIndex),
            );
            $this->cells[$rowIndex][] = $cell;
            $this->occupy($cell, $rowIndex);
            $this->measureCell($cell);
            $column += $cell->columnSpan;
            $this->columnCount = max($this->columnCount, $column);
        }
    }

    private static function span(Box $box, string $attribute, int $limit): int
    {
        return max(1, min($limit, (int) ($box->node->attribute($attribute) ?? 1)));
    }

    private function occupy(TableCell $cell, int $rowIndex): void
    {
        for ($row = $rowIndex; $row < $rowIndex + $cell->rowSpan; $row++) {
            for ($column = $cell->column; $column < $cell->column + $cell->columnSpan; $column++) {
                $this->occupied[$row][$column] = true;
            }
        }
    }

    private function measureCell(TableCell $cell): void
    {
        [$minimum, $maximum] = $this->intrinsic->outerSizes($cell->box);
        if ($this->width && str_ends_with($cell->box->style['width'] ?? '', '%')) {
            $maximum = max($maximum, $cell->box->length('width', $this->width) ?? 0.0);
        }
        if ($cell->columnSpan > 1) {
            $this->spanningWidths[] = [$cell, $minimum, $maximum];
            return;
        }
        $this->minimums[$cell->column] = max($this->minimums[$cell->column] ?? 0, $minimum);
        $this->maximums[$cell->column] = max($this->maximums[$cell->column] ?? 0, $maximum);
    }

    /** @param array<int,float> $widths */
    private function widenColumns(array &$widths, TableCell $cell, float $needed): void
    {
        $end = $cell->column + $cell->columnSpan;
        $available = $this->spacing * ($cell->columnSpan - 1);
        for ($column = $cell->column; $column < $end; $column++) {
            $available += $widths[$column];
        }
        if ($needed <= $available) {
            return;
        }
        for ($column = $cell->column; $column < $end; $column++) {
            $widths[$column] += ($needed - $available) / $cell->columnSpan;
        }
    }

    /** @return list<float> */
    public function columnPositions(float $x): array
    {
        $available = $this->width - $this->spacing * ($this->columnCount + 1);
        $totalMinimum = array_sum($this->minimums);
        $totalMaximum = array_sum($this->maximums);
        $positions = [$x + $this->spacing];
        for ($column = 0; $column < $this->columnCount; $column++) {
            $minimum = $this->minimums[$column];
            $maximum = $this->maximums[$column];
            $width = match (true) {
                $totalMaximum > $available && $totalMinimum >= $available => $minimum,
                $totalMaximum > $available => $minimum + ($available - $totalMinimum) * ($maximum - $minimum) / ($totalMaximum - $totalMinimum),
                $totalMaximum > 0 => $maximum + ($available - $totalMaximum) * $maximum / $totalMaximum,
                default => $maximum + $available / $this->columnCount,
            };
            $positions[] = $positions[$column] + $width + $this->spacing;
        }

        return $positions;
    }
}
