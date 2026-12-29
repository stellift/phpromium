<?php

declare(strict_types=1);

namespace Phpromium\Css;

final readonly class StyleRule
{
    private const LAYER_SHIFT = 54;
    private const SPECIFICITY_SHIFT = 30;
    private const SHEET_SHIFT = 20;
    private const POSITION_LIMIT = (1 << self::SHEET_SHIFT) - 1;

    public int $order;
    public bool $isDecidedByPath;
    public bool $isDecidedByLineage;

    public function __construct(public Selector $selector, public StyleBlock $block, public int $layerRank, int $sheetPosition, int $position)
    {
        $this->order = $layerRank << self::LAYER_SHIFT
            | $selector->specificity << self::SPECIFICITY_SHIFT
            | min(1023, $sheetPosition) << self::SHEET_SHIFT
            | min(self::POSITION_LIMIT, $position);
        $this->isDecidedByPath = $selector->isDecidedByPath(true);
        $this->isDecidedByLineage = $this->isDecidedByPath || $selector->isDecidedByLineage();
    }
}
