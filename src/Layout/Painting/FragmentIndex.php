<?php

declare(strict_types=1);

namespace Phpromium\Layout\Painting;

use Phpromium\Dom\Node;
use Phpromium\Layout\Fragment\BoxFragment;

final class FragmentIndex
{
    /** @var array<int,list<BoxFragment>> */
    private array $fragments = [];
    /** @var array<string,float> */
    public private(set) array $anchors = [];

    public function add(BoxFragment $fragment): void
    {
        $box = $fragment->box;
        if ($box->owner !== null) {
            return;
        }
        $this->fragments[spl_object_id($box->node)][] = $fragment;
        $id = $box->node->attributes['id'] ?? null;
        if ($id !== null) {
            $this->anchors[$id] ??= $fragment->pageY;
        }
    }

    /** @return list<BoxFragment> */
    public function of(Node $node): array
    {
        return $this->fragments[spl_object_id($node)] ?? [];
    }
}
