<?php

declare(strict_types=1);

namespace Phpromium\Shell;

use Phpromium\Graphics\PixelBounds;

final class Damage
{
    private const MAX_AREAS = 8;

    /** @var list<PixelBounds> */
    private array $areas = [];

    public function __construct(private PixelBounds $limits) {}

    public function limitTo(PixelBounds $limits): void
    {
        $this->limits = $limits;
        $this->areas = [];
    }

    public function add(PixelBounds $area): void
    {
        $area = $area->intersect($this->limits);
        if ($area->isEmpty()) {
            return;
        }
        foreach ($this->areas as $index => $other) {
            if ($other->overlaps($area->left, $area->top, $area->right, $area->bottom) || count($this->areas) >= self::MAX_AREAS) {
                unset($this->areas[$index]);
                $this->areas = array_values($this->areas);
                $this->add(self::union($area, $other));
                return;
            }
        }
        $this->areas[] = $area;
    }

    private static function union(PixelBounds $first, PixelBounds $second): PixelBounds
    {
        return new PixelBounds(
            min($first->left, $second->left),
            min($first->top, $second->top),
            max($first->right, $second->right),
            max($first->bottom, $second->bottom),
        );
    }

    /** @return list<PixelBounds> */
    public function take(): array
    {
        [$areas, $this->areas] = [$this->areas, []];

        return $areas;
    }
}
