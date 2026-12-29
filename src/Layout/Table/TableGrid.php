<?php

declare(strict_types=1);

namespace Phpromium\Layout\Table;

use Phpromium\Layout\Box;
use Phpromium\Layout\BoxTree;
use Phpromium\Layout\IntrinsicSizer;

final class TableGrid
{
    private const FULL = 100.0;

    public readonly float $spacing;
    /** @var list<TableColumn> */
    private array $columns = [];
    private readonly bool $isFixed;
    /** @var list<array{TableCell,TableColumn}> */
    private array $spanning = [];

    private function __construct(private readonly IntrinsicSizer $intrinsic, public readonly TableStructure $structure, Box $table)
    {
        $this->spacing = $table->style['border-collapse'] === 'collapse' ? 0.0 : $table->length('border-spacing', 0) ?? 0.0;
        $this->isFixed = ($table->style['table-layout'] ?? '') === 'fixed' && ($table->style['width'] ?? 'auto') !== 'auto';
        for ($index = 0; $index < $structure->columnCount; $index++) {
            $this->columns[] = new TableColumn();
        }
        $this->measureColumnBoxes();
        foreach ($this->isFixed ? array_slice($structure->cells, 0, 1) : $structure->cells as $cells) {
            array_walk($cells, $this->measureCell(...));
        }
        usort($this->spanning, static fn(array $first, array $second) => $first[0]->columnSpan <=> $second[0]->columnSpan);
        foreach ($this->spanning as [$cell, $needed]) {
            $this->widen(array_slice($this->columns, $cell->column, $cell->columnSpan), $needed, $this->spacing * ($cell->columnSpan - 1));
        }
        $this->limitPercentages();
    }

    public static function of(Box $table, IntrinsicSizer $intrinsic, BoxTree $tree): self
    {
        return $table->tableGrid ??= new self($intrinsic, new TableStructure($tree, $table), $table);
    }

    /** @return array{float,float} */
    public function intrinsicWidths(): array
    {
        $caption = array_reduce($this->structure->captions, fn(float $width, Box $caption) => max($width, $this->intrinsic->outerSizes($caption)[0]), 0.0);
        $spacing = $this->spacing * (count($this->columns) + 1);
        $minimum = $maximum = $elastic = $percentages = $estimate = 0.0;
        foreach ($this->columns as $column) {
            $minimum += $this->isFixed && $column->isFixed ? $column->maximum : $column->minimum;
            $maximum += $column->maximum;
            if ($column->percentage === null) {
                $elastic += $column->maximum;
            } elseif ($column->percentage > 0) {
                $percentages += $column->percentage;
                $estimate = max($estimate, $column->maximum * self::FULL / $column->percentage);
            }
        }
        if ($percentages > 0 && $percentages < self::FULL) {
            $estimate = max($estimate, $elastic * self::FULL / (self::FULL - $percentages));
        }

        return [max($caption, $minimum + $spacing), max($caption, $maximum + $spacing, $estimate + $spacing)];
    }

    /** @return list<float> */
    public function columnPositions(float $width): array
    {
        $available = $width - $this->spacing * (count($this->columns) + 1);
        $positions = [$this->spacing];
        $widths = $this->isFixed ? ColumnDistributor::distributeFixed($this->columns, $available) : ColumnDistributor::distribute($this->columns, $available);
        foreach ($widths as $column => $size) {
            $positions[] = $positions[$column] + $size + $this->spacing;
        }

        return $positions;
    }

    private function measureColumnBoxes(): void
    {
        foreach ($this->structure->columnBoxes as $index => $box) {
            $width = $box->style['width'] ?? 'auto';
            if ($width !== 'auto' && isset($this->columns[$index])) {
                $isRelative = str_ends_with($width, '%');
                $length = $isRelative ? 0.0 : $box->length('width', 0) ?? 0.0;
                $this->columns[$index]->encompass(0.0, $length, $isRelative ? (float) $width : null, !$isRelative);
            }
        }
    }

    private function measureCell(TableCell $cell): void
    {
        $box = $cell->box;
        $width = $box->style['width'] ?? 'auto';
        $isRelative = str_ends_with($width, '%');
        $isFixed = !$isRelative && $width !== 'auto';
        [$minimum, $maximum] = $this->intrinsic->outerSizes($box);
        if ($isFixed) {
            $minimum = $this->isFixed ? 0.0 : max($this->intrinsic->contentSizes($box)[0], $box->length('min-width', 0) ?? 0.0);
            $maximum = max($minimum, $maximum);
        } elseif ($this->isFixed) {
            $minimum = $maximum = 0.0;
        }
        $needed = $cell->columnSpan === 1 ? $this->columns[$cell->column] : new TableColumn();
        $needed->encompass($minimum, $maximum, $isRelative ? (float) $width : null, $isFixed);
        if ($cell->columnSpan > 1) {
            $this->spanning[] = [$cell, $needed];
        }
    }

    /** @param list<TableColumn> $columns */
    private function widen(array $columns, TableColumn $needed, float $spacing): void
    {
        if ($needed->percentage !== null) {
            self::sharePercentage($columns, $needed->percentage);
        }
        if ($this->isFixed) {
            foreach ($columns as $column) {
                $column->isElastic() && $needed->isFixed && $column->encompass(0.0, max(0.0, $needed->maximum - $spacing) / count($columns), null, true);
            }
            return;
        }
        $minimums = ColumnDistributor::distribute($columns, $needed->minimum - $spacing);
        $maximums = ColumnDistributor::distribute($columns, $needed->maximum - $spacing);
        foreach ($columns as $index => $column) {
            $column->minimum = max($column->minimum, $minimums[$index]);
            $column->maximum = max($column->maximum, $maximums[$index], $column->minimum);
        }
    }

    /** @param list<TableColumn> $columns */
    private static function sharePercentage(array $columns, float $percentage): void
    {
        $free = array_filter($columns, static fn(TableColumn $column) => $column->percentage === null);
        $missing = $percentage - array_sum(array_map(static fn(TableColumn $column) => $column->percentage ?? 0.0, $columns));
        $total = array_sum(array_column($free, 'maximum'));
        foreach ($missing > 0 ? $free : [] as $column) {
            $column->percentage = $missing * ($total > 0 ? $column->maximum / $total : 1 / count($free));
        }
    }

    private function limitPercentages(): void
    {
        $left = self::FULL;
        foreach ($this->columns as $column) {
            if ($column->percentage !== null) {
                $column->percentage = min($left, $column->percentage);
                $left -= $column->percentage;
            }
        }
    }
}
