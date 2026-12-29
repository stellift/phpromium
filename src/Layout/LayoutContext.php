<?php

declare(strict_types=1);

namespace Phpromium\Layout;

use Phpromium\Dom\Node;
use Phpromium\Layout\Display\DisplayList;

final class LayoutContext
{
    public readonly DisplayList $display;
    public readonly ReplacedSizer $replaced;
    public readonly IntrinsicSizer $intrinsic;
    public readonly ContainingBlock $viewport;
    public ContainingBlock $containingBlock;
    public FloatContext $floats;
    /** @var array<string,float> */
    public array $anchors = [];

    /** @param array<string,array> $images */
    public function __construct(public readonly array $images, float $viewportWidth)
    {
        $this->display = new DisplayList();
        $this->replaced = new ReplacedSizer($images);
        $this->intrinsic = new IntrinsicSizer($this->replaced);
        $this->viewport = $this->containingBlock = new ContainingBlock(0, 0, $viewportWidth);
        $this->floats = new FloatContext();
    }

    public function recordAnchor(Node $node, float $y): void
    {
        $id = $node->attribute('id');
        if ($id !== null) {
            $this->anchors[$id] = $y;
        }
    }
}
