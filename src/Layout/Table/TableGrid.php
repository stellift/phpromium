<?php

declare(strict_types=1);

namespace Phpromium\Layout\Table;

use Phpromium\Layout\Box;
use Phpromium\Layout\BoxTree;
use Phpromium\Layout\IntrinsicSizer;

final class TableGrid
{
    public readonly TableStructure $structure;
    /** @var list<float> */
    public private(set) array $minimums = [];
    /** @var list<float> */
    public private(set) array $maximums = [];
    public readonly float $spacing;
    /** @var list<array{TableCell,float,float}> */
    private array $spanningWidths = [];

    public function __construct(private readonly IntrinsicSizer $intrinsic, BoxTree $tree, Box $table, private readonly float $width)
    {
        $this->spacing = $table->style['border-collapse'] === 'collapse' ? 0 : $table->length('border-spacing', 0) ?? 0.0;
        $this->structure = new TableStructure($tree, $table);
        $this->minimums = $this->maximums = array_fill(0, $this->structure->columnCount, 0.0);
        foreach ($this->structure->cells as $cells) {
            array_walk($cells, $this->measureCell(...));
        }
        usort($this->spanningWidths, static fn(array $first, array $second) => $first[0]->columnSpan <=> $second[0]->columnSpan);
        foreach ($this->spanningWidths as [$cell, $minimum, $maximum]) {
            $this->widenColumns($cell, $minimum, $maximum);
        }
    }

    public function captionWidth(): float
    {
        return array_reduce($this->structure->captions, fn(float $width, Box $caption) => max($width, $this->intrinsic->outerSizes($caption)[0]), 0.0);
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
        $this->minimums[$cell->column] = max($this->minimums[$cell->column], $minimum);
        $this->maximums[$cell->column] = max($this->maximums[$cell->column], $maximum);
    }

    private function widenColumns(TableCell $cell, float $minimum, float $maximum): void
    {
        $spacing = $this->spacing * ($cell->columnSpan - 1);
        $minimums = array_slice($this->minimums, $cell->column, $cell->columnSpan);
        $maximums = array_slice($this->maximums, $cell->column, $cell->columnSpan);
        if ($minimum - $spacing > array_sum($minimums)) {
            array_splice($this->minimums, $cell->column, $cell->columnSpan, self::distribute($minimums, $maximums, $minimum - $spacing));
        }
        if ($maximum - $spacing > array_sum($maximums)) {
            array_splice($this->maximums, $cell->column, $cell->columnSpan, self::distribute($minimums, $maximums, $maximum - $spacing));
        }
        for ($column = $cell->column; $column < $cell->column + $cell->columnSpan; $column++) {
            $this->maximums[$column] = max($this->maximums[$column], $this->minimums[$column]);
        }
    }

    /** @return list<float> */
    public function columnPositions(float $x): array
    {
        $available = $this->width - $this->spacing * ($this->structure->columnCount + 1);
        $positions = [$x + $this->spacing];
        foreach (self::distribute($this->minimums, $this->maximums, $available) as $column => $width) {
            $positions[] = $positions[$column] + $width + $this->spacing;
        }

        return $positions;
    }

    /**
     * @param list<float> $minimums
     * @param list<float> $maximums
     * @return list<float>
     */
    private static function distribute(array $minimums, array $maximums, float $available): array
    {
        $totalMinimum = array_sum($minimums);
        $totalMaximum = array_sum($maximums);

        return array_map(static fn(float $minimum, float $maximum) => match (true) {
            $totalMaximum > $available && $totalMinimum >= $available => $minimum,
            $totalMaximum > $available => $minimum + ($available - $totalMinimum) * ($maximum - $minimum) / ($totalMaximum - $totalMinimum),
            $totalMaximum > 0 => $maximum + ($available - $totalMaximum) * $maximum / $totalMaximum,
            default => $available / count($maximums),
        }, $minimums, $maximums);
    }
}
