<?php

declare(strict_types=1);

namespace Phpromium\Layout\Grid;

final class GridAreas
{
    public private(set) int $rowCount = 0;
    public private(set) int $columnCount = 0;
    /** @var array<string,array{int,int,int,int}> */
    private array $areas = [];

    public function __construct(string $source)
    {
        preg_match_all('/"([^"]*)"|\'([^\']*)\'/', $source, $matches, PREG_SET_ORDER);
        foreach ($matches as $row => $match) {
            $names = preg_split('/\s+/', $match[2] ?? $match[1], -1, PREG_SPLIT_NO_EMPTY);
            $this->columnCount = max($this->columnCount, count($names));
            foreach ($names as $column => $name) {
                $this->extend($name, $row, $column);
            }
        }
        $this->rowCount = count($matches);
    }

    private function extend(string $name, int $row, int $column): void
    {
        if (trim($name, '.') === '') {
            return;
        }
        [$top, $bottom, $left, $right] = $this->areas[$name] ?? [$row, $row + 1, $column, $column + 1];
        $this->areas[$name] = [$top, max($bottom, $row + 1), min($left, $column), max($right, $column + 1)];
    }

    public function nameLines(GridTemplate $rows, GridTemplate $columns): void
    {
        foreach ($this->areas as $name => [$top, $bottom, $left, $right]) {
            $rows->nameLine("$name-start", $top);
            $rows->nameLine("$name-end", $bottom);
            $columns->nameLine("$name-start", $left);
            $columns->nameLine("$name-end", $right);
        }
    }
}
