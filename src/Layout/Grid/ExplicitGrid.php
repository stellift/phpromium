<?php

declare(strict_types=1);

namespace Phpromium\Layout\Grid;

use Phpromium\Css\Splitter;
use Phpromium\Layout\Box;

final class ExplicitGrid
{
    /** @var list<GridTrack> */
    public private(set) array $rows = [];
    /** @var list<GridTrack> */
    public private(set) array $columns = [];
    /** @var list<GridItem> */
    public private(set) array $items = [];
    public private(set) float $rowGap;
    public readonly float $columnGap;

    /** @var array<string,list<int>> */
    public readonly array $rowLines;
    /** @var array<string,list<int>> */
    public readonly array $columnLines;
    public readonly GridLineResolver $lines;

    /** @param list<Box> $boxes */
    public function __construct(private readonly Box $container, array $boxes, ?float $width, ?float $height, ?Subgrid $subgrid = null, float $minHeight = 0.0, float $maxHeight = INF)
    {
        $style = $container->style;
        $this->rowGap = $subgrid?->rows?->gap ?? $container->length('row-gap', $height ?? 0.0) ?? 0.0;
        $this->columnGap = $subgrid?->columns?->gap ?? $container->length('column-gap', $width ?? 0.0) ?? 0.0;
        $rows = GridTemplate::create($style['grid-template-rows'] ?? 'none', $container->fontSize, $height, $this->rowGap, $subgrid?->rows, $minHeight, $maxHeight);
        $columns = GridTemplate::create($style['grid-template-columns'] ?? 'none', $container->fontSize, $width, $this->columnGap, $subgrid?->columns);
        $areas = new GridAreas($style['grid-template-areas'] ?? '');
        $areas->nameLines($rows, $columns);
        $this->lines = new GridLineResolver($rows, $columns, $areas);
        foreach ($boxes as $box) {
            if (!$box->isAbsolute) {
                $this->items[] = $this->lines->resolve($box);
            }
        }
        [$leadingRows, $leadingColumns] = $this->lines->shift($this->items);
        $this->rowLines = self::shiftLines($rows->lines, $leadingRows);
        $this->columnLines = self::shiftLines($columns->lines, $leadingColumns);
        $rowCount = $rows->isInherited ? count($rows->tracks) : max(count($rows->tracks), $areas->rowCount);
        $rowCount += $leadingRows;
        $columnCount = $columns->isInherited ? count($columns->tracks) : max(count($columns->tracks), $areas->columnCount);
        $columnCount += $leadingColumns;
        GridPlacer::place($this->items, $style['grid-auto-flow'] ?? 'row', $rowCount, $columnCount, $rows->isInherited, $columns->isInherited);
        $rowCount = $rowCount === $leadingRows ? 0 : $rowCount;
        $columnCount = $columnCount === $leadingColumns ? 0 : $columnCount;
        foreach ($this->items as $item) {
            [$item->row, $item->rowSpan] = $rows->limit($item->row, $item->rowSpan);
            [$item->column, $item->columnSpan] = $columns->limit($item->column, $item->columnSpan);
            $rowCount = max($rowCount, $item->row + $item->rowSpan);
            $columnCount = max($columnCount, $item->column + $item->columnSpan);
        }
        $this->rows = self::extend($rows->tracks, $leadingRows, $rowCount, $style['grid-auto-rows'] ?? 'auto', $container->fontSize, $height);
        $this->columns = self::extend($columns->tracks, $leadingColumns, max(1, $columnCount), $style['grid-auto-columns'] ?? 'auto', $container->fontSize, $width);
        $this->collapseEmpty($this->columns, 'column', 'columnSpan');
        $this->collapseEmpty($this->rows, 'row', 'rowSpan');
    }

    /**
     * @param list<GridTrack> $tracks
     * @return list<GridTrack>
     */
    private static function extend(array $tracks, int $leading, int $count, string $automatic, float $fontSize, ?float $available): array
    {
        $sizes = Splitter::split($automatic, ' ') ?: ['auto'];
        $parse = static fn(int $index) => GridTrack::parse($sizes[$index % count($sizes)], $fontSize, $available);
        $before = [];
        for ($index = 0; $index < $leading; $index++) {
            array_unshift($before, $parse(count($sizes) - 1 - $index % count($sizes)));
        }
        $tracks = [...$before, ...$tracks];
        for ($index = 0; count($tracks) < $count; $index++) {
            $tracks[] = $parse($index);
        }

        return array_slice($tracks, 0, $count);
    }

    /**
     * @param array<string,list<int>> $lines
     * @return array<string,list<int>>
     */
    private static function shiftLines(array $lines, int $offset): array
    {
        return $offset === 0 ? $lines : array_map(static fn(array $positions) => array_map(static fn(int $line) => $line + $offset, $positions), $lines);
    }

    public function hasRelativeRows(): bool
    {
        return str_contains($this->container->style['row-gap'] ?? '', '%')
            || array_any($this->rows, static fn(GridTrack $track) => $track->isUnresolved());
    }

    public function hasFlexibleRows(): bool
    {
        return array_any($this->rows, static fn(GridTrack $track) => $track->isFlexible());
    }

    public function resolveRows(float $height): void
    {
        $this->rowGap = $this->container->length('row-gap', $height) ?? 0.0;
        $this->rows = array_map(static fn(GridTrack $track) => $track->withAvailable($height), $this->rows);
    }

    /** @param list<GridTrack> $tracks */
    private function collapseEmpty(array $tracks, string $start, string $span): void
    {
        foreach ($tracks as $index => $track) {
            $track->isCollapsed = $track->isAutoFit
                && !array_any($this->items, static fn(GridItem $item) => $item->$start <= $index && $index < $item->$start + $item->$span);
        }
    }
}
