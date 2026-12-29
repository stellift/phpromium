<?php

declare(strict_types=1);

namespace Phpromium\Layout\Grid;

final class GridPlacer
{
    /** @var array<int,array<int,true>> */
    private array $occupied = [];
    /** @var array<int,true> */
    private array $placed = [];
    private int $cursorMajor = 0;
    private int $cursorMinor = 0;

    private function __construct(private readonly bool $isColumnFlow, private readonly bool $isDense, private int $minorCount) {}

    /** @param list<GridItem> $items */
    public static function place(array $items, string $flow, int $rowCount, int $columnCount, bool $hasFixedRows, bool $hasFixedColumns): void
    {
        $isColumnFlow = str_contains($flow, 'column');
        $placer = new self($isColumnFlow, str_contains($flow, 'dense'), max(1, $isColumnFlow ? $rowCount : $columnCount));
        if (!($isColumnFlow ? $hasFixedRows : $hasFixedColumns)) {
            foreach ($items as $item) {
                [, , $minor, $minorSpan] = $placer->axes($item);
                $placer->minorCount = max($placer->minorCount, ($minor ?? 0) + $minorSpan);
            }
        }
        $placer->placeWhere($items, static fn(?int $major, ?int $minor) => $major !== null && $minor !== null);
        $placer->placeWhere($items, static fn(?int $major, ?int $minor) => $major !== null);
        $placer->placeWhere($items, static fn() => true);
    }

    /** @return array{?int,int,?int,int} */
    private function axes(GridItem $item): array
    {
        return $this->isColumnFlow
            ? [$item->column, $item->columnSpan, $item->row, $item->rowSpan]
            : [$item->row, $item->rowSpan, $item->column, $item->columnSpan];
    }

    /** @param list<GridItem> $items */
    private function placeWhere(array $items, callable $accepts): void
    {
        foreach ($items as $item) {
            [$major, $majorSpan, $minor, $minorSpan] = $this->axes($item);
            if (isset($this->placed[spl_object_id($item)]) || !$accepts($major, $minor)) {
                continue;
            }
            [$major, $minor] = match (true) {
                $major !== null && $minor !== null => [$major, $minor],
                $major !== null => $this->findMinor($major, $majorSpan, $minorSpan),
                $minor !== null => $this->findMajor($minor, $majorSpan, $minorSpan),
                default => $this->findCell($majorSpan, $minorSpan),
            };
            $this->occupy($item, $major, $majorSpan, $minor, $minorSpan);
        }
    }

    private function occupy(GridItem $item, int $major, int $majorSpan, int $minor, int $minorSpan): void
    {
        $this->placed[spl_object_id($item)] = true;
        [$item->row, $item->column] = $this->isColumnFlow ? [$minor, $major] : [$major, $minor];
        for ($line = $major; $line < $major + $majorSpan; $line++) {
            for ($cell = $minor; $cell < $minor + $minorSpan; $cell++) {
                $this->occupied[$line][$cell] = true;
            }
        }
    }

    private function isFree(int $major, int $majorSpan, int $minor, int $minorSpan): bool
    {
        for ($line = $major; $line < $major + $majorSpan; $line++) {
            for ($cell = $minor; $cell < $minor + $minorSpan; $cell++) {
                if (isset($this->occupied[$line][$cell])) {
                    return false;
                }
            }
        }

        return true;
    }

    /** @return array{int,int} */
    private function findMinor(int $major, int $majorSpan, int $minorSpan): array
    {
        for ($minor = 0; !$this->isFree($major, $majorSpan, $minor, $minorSpan); $minor++);
        $this->minorCount = max($this->minorCount, $minor + $minorSpan);

        return [$major, $minor];
    }

    /** @return array{int,int} */
    private function findMajor(int $minor, int $majorSpan, int $minorSpan): array
    {
        $major = 0;
        if (!$this->isDense) {
            $major = $this->cursorMajor + ($minor < $this->cursorMinor ? 1 : 0);
        }
        while (!$this->isFree($major, $majorSpan, $minor, $minorSpan)) {
            $major++;
        }
        [$this->cursorMajor, $this->cursorMinor] = [$major, $minor];

        return [$major, $minor];
    }

    /** @return array{int,int} */
    private function findCell(int $majorSpan, int $minorSpan): array
    {
        [$major, $minor] = $this->isDense ? [0, 0] : [$this->cursorMajor, $this->cursorMinor];
        $minorSpan = min($minorSpan, $this->minorCount);
        while ($minor + $minorSpan > $this->minorCount || !$this->isFree($major, $majorSpan, $minor, $minorSpan)) {
            $minor++;
            if ($minor + $minorSpan > $this->minorCount) {
                $minor = 0;
                $major++;
            }
        }
        [$this->cursorMajor, $this->cursorMinor] = [$major, $minor];

        return [$major, $minor];
    }
}
