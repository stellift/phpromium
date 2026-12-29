<?php

declare(strict_types=1);

namespace Phpromium\Layout\Painting;

use Phpromium\Layout\Display\DisplayList;
use Phpromium\Layout\Display\PopEffectItem;

final class EffectStack
{
    private ?EffectChain $current = null;

    public function __construct(private readonly DisplayList $display) {}

    public function switchTo(?EffectChain $target): void
    {
        if ($target === $this->current) {
            return;
        }
        $missing = [];
        $common = $target;
        while (($common?->depth ?? 0) > ($this->current?->depth ?? 0)) {
            $missing[] = $common;
            $common = $common->parent;
        }
        while ($this->current !== $common) {
            if (($common?->depth ?? 0) === $this->current->depth) {
                $missing[] = $common;
                $common = $common->parent;
            }
            $this->pop();
        }
        foreach (array_reverse($missing) as $chain) {
            $this->display->add($chain->push);
        }
        $this->current = $target;
    }

    private function pop(): void
    {
        $push = $this->current->push;
        $this->display->add(new PopEffectItem($push->x, $push->y, $push->width, $push->height, $push->node));
        $this->current = $this->current->parent;
    }
}
