<?php

declare(strict_types=1);

namespace Phpromium\Layout\Painting;

use Phpromium\Layout\Fragment\BoxFragment;
use Phpromium\Layout\Fragment\TextFragment;

final class PaintGroup
{
    /** @var list<BoxFragment> */
    public array $blocks = [];
    /** @var list<PaintGroup> */
    public array $floats = [];
    /** @var list<BoxFragment|TextFragment|PaintGroup> */
    public array $inlines = [];

    public function __construct(public readonly BoxFragment $root, public readonly PaintLayers $layers) {}
}
