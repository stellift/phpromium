<?php

declare(strict_types=1);

namespace Phpromium\Layout\Painting;

use Phpromium\Layout\Display\PushEffectItem;

final class EffectChain
{
    public readonly int $depth;

    public function __construct(public readonly ?EffectChain $parent, public readonly PushEffectItem $push)
    {
        $this->depth = $parent === null ? 1 : $parent->depth + 1;
    }

    public static function extend(?self $parent, ?PushEffectItem $push): ?self
    {
        return $push === null ? $parent : new self($parent, $push);
    }

    /** @return list<PushEffectItem> */
    public static function pushes(?self $chain): array
    {
        $pushes = [];
        for (; $chain !== null; $chain = $chain->parent) {
            array_unshift($pushes, $chain->push);
        }

        return $pushes;
    }
}
