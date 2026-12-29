<?php

declare(strict_types=1);

namespace Phpromium\Layout\Flex;

final class FlexLine
{
    private const TOLERANCE = 0.01;

    public float $crossSize = 0.0;
    public float $ascent = 0.0;
    private float $occupied = 0.0;

    /** @param list<FlexItem> $items */
    private function __construct(private readonly float $gap, public array $items = []) {}

    /**
     * @param list<FlexItem> $items
     * @return list<FlexLine>
     */
    public static function breakItems(array $items, float $limit, float $gap, bool $wraps): array
    {
        $lines = [];
        $line = null;
        foreach ($items as $item) {
            $size = $item->hypothetical + $item->mainMargins;
            if ($line === null || ($wraps && $line->occupied + $gap + $size > $limit + self::TOLERANCE)) {
                $lines[] = $line = new self($gap);
            }
            $line->occupied += ($line->items === [] ? 0.0 : $gap) + $size;
            $line->items[] = $item;
        }

        return $lines;
    }

    public function hypotheticalSize(): float
    {
        return $this->occupied;
    }

    public function free(float $containerSize): float
    {
        $free = $containerSize - $this->gap * (count($this->items) - 1);
        foreach ($this->items as $item) {
            $free -= $item->target + $item->mainMargins;
        }

        return $free;
    }

    public function resolveLengths(float $containerSize): void
    {
        $isGrowing = $this->occupied < $containerSize;
        foreach ($this->items as $item) {
            $item->isFrozen = $isGrowing
                ? $item->grow <= 0 || $item->base > $item->hypothetical
                : $item->shrink <= 0 || $item->base < $item->hypothetical;
        }
        $initialFree = $this->remainingSpace($containerSize);
        for ($pass = count($this->items); $pass >= 0; $pass--) {
            $active = array_filter($this->items, static fn(FlexItem $item) => !$item->isFrozen);
            if ($active === []) {
                return;
            }
            $this->distribute($active, $this->limitedSpace($active, $containerSize, $initialFree, $isGrowing), $isGrowing);
        }
    }

    private function remainingSpace(float $containerSize): float
    {
        $free = $containerSize - $this->gap * (count($this->items) - 1);
        foreach ($this->items as $item) {
            $free -= ($item->isFrozen ? $item->target : $item->base) + $item->mainMargins;
        }

        return $free;
    }

    /** @param array<int,FlexItem> $active */
    private function limitedSpace(array $active, float $containerSize, float $initialFree, bool $isGrowing): float
    {
        $free = $this->remainingSpace($containerSize);
        $factors = array_sum(array_column($active, $isGrowing ? 'grow' : 'shrink'));
        $partial = $initialFree * $factors;

        return $factors < 1 && abs($partial) < abs($free) ? $partial : $free;
    }

    /** @param array<int,FlexItem> $active */
    private function distribute(array $active, float $free, bool $isGrowing): void
    {
        $total = 0.0;
        foreach ($active as $item) {
            $total += $isGrowing ? $item->grow : $item->shrink * ($item->base - $item->edges);
        }
        $violation = 0.0;
        $violations = [];
        foreach ($active as $index => $item) {
            $share = $total > 0 ? ($isGrowing ? $item->grow : $item->shrink * ($item->base - $item->edges)) / $total : 0.0;
            $size = $item->base + ($isGrowing ? max(0.0, $free) : min(0.0, $free)) * $share;
            $item->target = max($item->minimum, min($item->maximum, $size));
            $violations[$index] = $item->target - $size;
            $violation += $violations[$index];
        }
        foreach ($active as $index => $item) {
            $item->isFrozen = abs($violation) < self::TOLERANCE || ($violation > 0 ? $violations[$index] > 0 : $violations[$index] < 0);
        }
    }
}
