<?php

declare(strict_types=1);

namespace Phpromium\Layout\Table;

use Phpromium\Dom\Node;
use Phpromium\Layout\Box;
use Phpromium\Layout\BoxTree;

final class TableStructure
{
    private const MAX_COLUMN_SPAN = 100;

    /** @var list<list<Box>> */
    private array $rows = [];
    /** @var list<Box> */
    public private(set) array $captions = [];
    /** @var list<?Box> */
    public private(set) array $rowBoxes = [];
    /** @var list<?Box> */
    public private(set) array $groups = [];
    /** @var array<int,list<TableCell>> */
    public private(set) array $cells = [];
    /** @var array<int,array<int,TableCell>> */
    public private(set) array $slots = [];
    /** @var list<Box> */
    public private(set) array $columnBoxes = [];
    public private(set) int $columnCount = 0;

    public function __construct(private readonly BoxTree $tree, Box $table)
    {
        $this->collectRows($table);
        foreach ($this->rows as $index => $row) {
            $this->addRow($row, $index);
        }
    }

    private function collectRows(Box $parent, ?Box $group = null): void
    {
        $looseCells = [];
        foreach ($this->tree->children($parent) as $child) {
            if ($child->isAbsolute) {
                continue;
            }
            if ($child->display === 'table-caption' || $child->display === 'table-row' || $child->display === 'table-row-group'
                || $child->display === 'table-header-group' || $child->display === 'table-footer-group') {
                $this->addLooseRow($looseCells, $group);
                $this->collectPart($child, $group);
            } elseif ($child->node->tag === 'colgroup' || $child->node->tag === 'col') {
                $this->addColumnBox($child);
            } else {
                $looseCells[] = $child;
            }
        }
        $this->addLooseRow($looseCells, $group);
    }

    private function addColumnBox(Box $box): void
    {
        $columns = $box->node->tag === 'col' ? [] : array_filter($box->node->children, static fn(Node $node) => $node->tag === 'col');
        foreach ($columns as $column) {
            $this->addColumnBox(new Box($column, $column->style, 'block', isItem: true));
        }
        if ($columns === []) {
            array_push($this->columnBoxes, ...array_fill(0, self::span($box, 'span', self::MAX_COLUMN_SPAN), $box));
        }
    }

    private function collectPart(Box $part, ?Box $group): void
    {
        if ($part->display === 'table-caption') {
            $this->captions[] = $part;
        } elseif ($part->display === 'table-row') {
            $this->rows[] = $this->tree->children($part);
            $this->rowBoxes[] = $part;
            $this->groups[] = $group;
        } else {
            $this->collectRows($part, $part);
        }
    }

    /** @param list<Box> $cells */
    private function addLooseRow(array &$cells, ?Box $group): void
    {
        if ($cells !== []) {
            $this->rows[] = $cells;
            $this->rowBoxes[] = null;
            $this->groups[] = $group;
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
            while (isset($this->slots[$rowIndex][$column])) {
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
                $this->slots[$row][$column] = $cell;
            }
        }
    }
}
