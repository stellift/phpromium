<?php

declare(strict_types=1);

namespace Phpromium\Layout;

use Phpromium\Css\Viewport;
use Phpromium\Layout\Inline\LineClamp;

final class LayoutContext
{
    public readonly BoxTree $tree;
    public readonly ReplacedBoxSizer $replaced;
    public readonly IntrinsicSizer $intrinsic;
    public readonly BoxSizer $sizer;
    public readonly float $viewportHeight;
    public FloatContext $floats;
    public float $originX = 0.0;
    public float $originY = 0.0;
    public bool $isHeightQueried = false;
    public bool $isInColumns = false;
    public ?LineClamp $lineClamp = null;

    /** @param array<string,array> $images */
    public function __construct(array $images, public readonly float $viewportWidth, public readonly bool $isQuirky = false, public readonly bool $hasQuirkyLines = false, ?BoxMemory $memory = null)
    {
        $this->viewportHeight = Viewport::$height;
        $this->tree = new BoxTree($memory);
        $this->replaced = new ReplacedBoxSizer(new ReplacedSizer($images));
        $this->intrinsic = new IntrinsicSizer($this->replaced, $this->tree);
        $this->sizer = new BoxSizer($this->intrinsic);
        $this->floats = new FloatContext();
    }

    public function passesHeightThrough(Box $box): bool
    {
        return $box->isAnonymous || ($this->isQuirky && ($box->display === 'block' || $box->display === 'list-item')
            && (!$box->isIsolated || $box->node->tag === 'html') && ($box->style['height'] ?? 'auto') === 'auto');
    }
}
