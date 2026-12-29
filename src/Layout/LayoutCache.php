<?php

declare(strict_types=1);

namespace Phpromium\Layout;

use Phpromium\Layout\Fragment\BoxFragment;

final class LayoutCache
{
    private const MAX_ENTRIES = 8;

    /** @var list<array{Constraints,BoxFragment}> */
    private array $entries = [];

    public function clear(): void
    {
        $this->entries = [];
    }

    public function find(Constraints $constraints): ?BoxFragment
    {
        foreach ($this->entries as [$known, $fragment]) {
            if (!$known->hasSameWidths($constraints) || ($fragment->usesContainerHeight && $known->containerHeight !== $constraints->containerHeight)) {
                continue;
            }
            if ($fragment->hasRelativeHeights && $known->hasIndefiniteHeight !== $constraints->hasIndefiniteHeight) {
                continue;
            }
            if ($known->height === $constraints->height) {
                return $fragment;
            }
            if ($constraints->height !== null && !$fragment->usesOwnHeight) {
                return $this->remember($constraints, $fragment->withHeight($constraints->height));
            }
        }

        return null;
    }

    public function remember(Constraints $constraints, BoxFragment $fragment): BoxFragment
    {
        if (count($this->entries) >= self::MAX_ENTRIES) {
            array_pop($this->entries);
        }
        array_unshift($this->entries, [$constraints, $fragment]);

        return $fragment;
    }
}
