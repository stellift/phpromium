<?php

declare(strict_types=1);

namespace Phpromium\Layout\Flex;

final class FlexLine
{
    private const TOLERANCE = 0.5;
    private const MAX_PASSES = 4;

    /** @var list<FlexItem> */
    public array $items = [];
    public private(set) float $free = 0.0;
    private float $occupied = 0.0;

    public function __construct(private readonly float $width, private readonly float $gap) {}

    public function hasRoomFor(FlexItem $item): bool
    {
        return $this->items === [] || $this->occupied + $this->gap + $item->size <= $this->width + self::TOLERANCE;
    }

    public function add(FlexItem $item): void
    {
        $this->occupied += ($this->items === [] ? 0 : $this->gap) + $item->size;
        $this->items[] = $item;
    }

    public function resolveSizes(): void
    {
        $this->free = $this->width - $this->gap * (count($this->items) - 1) - array_sum(array_column($this->items, 'size'));
        if ($this->free > 0) {
            $this->freezeUndersizedItems();
        }
        for ($pass = 0; $pass < self::MAX_PASSES && abs($this->free) > self::TOLERANCE; $pass++) {
            $isDistributed = $this->free > 0 ? $this->growItems() : $this->shrinkItems();
            if (!$isDistributed) {
                break;
            }
        }
        $this->free = max(0, $this->free);
    }

    private function freezeUndersizedItems(): void
    {
        while (($item = $this->findUndersizedItem()) !== null) {
            $this->free -= $item->minimum - $item->size;
            $item->size = $item->minimum;
            $item->grow = 0.0;
        }
    }

    private function findUndersizedItem(): ?FlexItem
    {
        $totalGrow = max(1, array_sum(array_column($this->items, 'grow')));

        return array_find(
            $this->items,
            fn(FlexItem $item) => $item->size + max(0, $this->free) * $item->grow / $totalGrow < $item->minimum - self::TOLERANCE,
        );
    }

    private function growItems(): bool
    {
        $growable = array_filter($this->items, static fn(FlexItem $item) => $item->size < $item->maximum);
        $totalGrow = array_sum(array_column($growable, 'grow'));
        if ($totalGrow <= 0) {
            return false;
        }
        $free = $this->free;
        foreach ($growable as $item) {
            $this->resize($item, min($item->maximum, $item->size + $free * $item->grow / max(1, $totalGrow)));
        }

        return true;
    }

    private function shrinkItems(): bool
    {
        $shrinkable = array_filter($this->items, static fn(FlexItem $item) => $item->size > $item->minimum);
        $totalShrink = array_sum(array_map(static fn(FlexItem $item) => $item->shrink * $item->size, $shrinkable));
        if ($totalShrink <= 0) {
            return false;
        }
        $free = $this->free;
        foreach ($shrinkable as $item) {
            $this->resize($item, max($item->minimum, $item->size + $free * $item->shrink * $item->size / $totalShrink));
        }

        return true;
    }

    private function resize(FlexItem $item, float $size): void
    {
        $this->free -= $size - $item->size;
        $item->size = $size;
    }

    public function autoMarginCount(): int
    {
        $count = 0;
        foreach ($this->items as $item) {
            $count += (int) $item->hasAutoMargin('left') + (int) $item->hasAutoMargin('right');
        }

        return $count;
    }

    /** @return array{float,float} */
    public function justify(string $justification): array
    {
        $count = count($this->items);

        return match ($justification) {
            'center' => [$this->free / 2, 0],
            'flex-end', 'end', 'right' => [$this->free, 0],
            'space-between' => [0, $count > 1 ? $this->free / ($count - 1) : 0],
            'space-around' => [$this->free / $count / 2, $this->free / $count],
            'space-evenly' => [$this->free / ($count + 1), $this->free / ($count + 1)],
            default => [0, 0],
        };
    }
}
