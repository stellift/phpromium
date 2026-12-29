<?php

declare(strict_types=1);

namespace Phpromium\Layout\Grid;

use Phpromium\Layout\Box;

final class GridLineResolver
{
    private int $leadingRows = 0;
    private int $leadingColumns = 0;

    public function __construct(private readonly GridTemplate $rows, private readonly GridTemplate $columns, private readonly GridAreas $areas) {}

    public function resolve(Box $box): GridItem
    {
        $style = $box->style;
        [$row, $rowSpan] = self::range($style['grid-row-start'] ?? 'auto', $style['grid-row-end'] ?? 'auto', $this->rows, max(count($this->rows->tracks), $this->areas->rowCount));
        [$column, $columnSpan] = self::range($style['grid-column-start'] ?? 'auto', $style['grid-column-end'] ?? 'auto', $this->columns, max(count($this->columns->tracks), $this->areas->columnCount));

        [$row, $rowSpan] = $this->rows->limit($row, $rowSpan);
        [$column, $columnSpan] = $this->columns->limit($column, $columnSpan);

        return new GridItem($box, $row, $rowSpan, $column, $columnSpan);
    }

    /**
     * @param list<GridItem> $items
     * @return array{int,int}
     */
    public function shift(array $items): array
    {
        foreach ($items as $item) {
            $this->leadingRows = max($this->leadingRows, -($item->row ?? 0));
            $this->leadingColumns = max($this->leadingColumns, -($item->column ?? 0));
        }
        foreach ($items as $item) {
            $item->row = $item->row === null ? null : $item->row + $this->leadingRows;
            $item->column = $item->column === null ? null : $item->column + $this->leadingColumns;
        }

        return [$this->leadingRows, $this->leadingColumns];
    }

    /** @return array{?int,?int,?int,?int} */
    public function edges(Box $box): array
    {
        $style = $box->style;
        $rowCount = max(count($this->rows->tracks), $this->areas->rowCount);
        $columnCount = max(count($this->columns->tracks), $this->areas->columnCount);

        $rows = self::area($style['grid-row-start'] ?? 'auto', $style['grid-row-end'] ?? 'auto', $this->rows, $rowCount, $this->leadingRows);
        $columns = self::area($style['grid-column-start'] ?? 'auto', $style['grid-column-end'] ?? 'auto', $this->columns, $columnCount, $this->leadingColumns);

        return [...$rows, ...$columns];
    }

    /** @return array{?int,?int} */
    private static function area(string $start, string $end, GridTemplate $template, int $trackCount, int $offset): array
    {
        [$first, $startSpan] = self::line($start, $template, $trackCount, 'start');
        [$last, $endSpan] = self::line($end, $template, $trackCount, 'end');
        if ($first !== null && $last !== null) {
            [$first, $last] = [min($first, $last), $first === $last ? $first + 1 : max($first, $last)];
        } elseif ($first !== null && $endSpan !== null) {
            $last = $first + $endSpan;
        } elseif ($last !== null && $startSpan !== null) {
            $first = $last - $startSpan;
        }

        return [$first === null ? null : $first + $offset, $last === null ? null : $last + $offset];
    }

    /** @return array{?int,int} */
    private static function range(string $start, string $end, GridTemplate $template, int $trackCount): array
    {
        [$startLine, $startSpan] = self::line($start, $template, $trackCount, 'start');
        [$endLine, $endSpan] = self::line($end, $template, $trackCount, 'end');
        if ($startLine !== null && $endLine !== null) {
            [$first, $last] = [min($startLine, $endLine), max($startLine, $endLine)];
            return [$first, max(1, $last - $first)];
        }
        if ($startLine !== null) {
            return [$startLine, $endSpan ?? 1];
        }
        $span = $startSpan ?? $endSpan ?? 1;

        return $endLine === null ? [null, $span] : [$endLine - $span, $span];
    }

    /** @return array{?int,?int} */
    private static function line(string $value, GridTemplate $template, int $trackCount, string $edge): array
    {
        $value = trim($value);
        if ($value === 'auto' || $value === '') {
            return [null, null];
        }
        $number = preg_match('/(?<![\w-])-?\d+(?![\w-])/', $value, $match) ? (int) $match[0] : null;
        if (preg_match('/^span\b|\bspan$/', $value)) {
            return [null, max(1, $number ?? 1)];
        }
        $name = trim(preg_replace('/(?<![\w-])-?\d+(?![\w-])/', '', $value));
        if ($name === '') {
            return [$number > 0 ? $number - 1 : $trackCount + 1 + $number, null];
        }
        $lines = $template->lines[$name] ?? $template->lines["$name-$edge"] ?? [];
        $index = $number === null || $number > 0 ? ($number ?? 1) - 1 : count($lines) + $number;

        if (isset($lines[$index])) {
            return [$lines[$index], null];
        }

        return [$index < 0 ? $index : $trackCount + 1 + $index - count($lines), null];
    }
}
