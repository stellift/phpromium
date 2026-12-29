<?php

declare(strict_types=1);

namespace Phpromium\Layout\Display;

final class DisplayList
{
    private const NEGLIGIBLE_SHIFT = 0.01;

    /** @var list<DisplayItem> */
    public array $items = [];

    public function add(DisplayItem $item): void
    {
        $this->items[] = $item;
    }

    /** @param list<DisplayItem> $items */
    public function append(array $items): void
    {
        array_push($this->items, ...$items);
    }

    public function count(): int
    {
        return count($this->items);
    }

    /** @return list<DisplayItem> */
    public function takeFrom(int $start): array
    {
        return array_splice($this->items, $start);
    }

    public function shift(int $start, float $dx, float $dy, ?int $end = null): void
    {
        if (abs($dx) < self::NEGLIGIBLE_SHIFT && abs($dy) < self::NEGLIGIBLE_SHIFT) {
            return;
        }
        $end ??= count($this->items);
        for ($index = $start; $index < $end; $index++) {
            $this->items[$index]->moveBy($dx, $dy);
        }
    }
}
