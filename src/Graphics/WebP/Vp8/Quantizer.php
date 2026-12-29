<?php

declare(strict_types=1);

namespace Phpromium\Graphics\WebP\Vp8;

final class Quantizer
{
    private const MAX_INDEX = 127;
    private const MIN_SECOND_ORDER_AC = 8;
    private const MAX_CHROMA_DC = 132;

    public readonly int $lumaDc;
    public readonly int $lumaAc;
    public readonly int $secondOrderDc;
    public readonly int $secondOrderAc;
    public readonly int $chromaDc;
    public readonly int $chromaAc;

    public function __construct(int $index, int $lumaDcDelta, int $secondOrderDcDelta, int $secondOrderAcDelta, int $chromaDcDelta, int $chromaAcDelta)
    {
        $this->lumaDc = self::dcStep($index + $lumaDcDelta);
        $this->lumaAc = self::acStep($index);
        $this->secondOrderDc = 2 * self::dcStep($index + $secondOrderDcDelta);
        $this->secondOrderAc = max(self::MIN_SECOND_ORDER_AC, intdiv(self::acStep($index + $secondOrderAcDelta) * 155, 100));
        $this->chromaDc = min(self::MAX_CHROMA_DC, self::dcStep($index + $chromaDcDelta));
        $this->chromaAc = self::acStep($index + $chromaAcDelta);
    }

    private static function dcStep(int $index): int
    {
        return QuantizerTables::DC_STEPS[max(0, min(self::MAX_INDEX, $index))];
    }

    private static function acStep(int $index): int
    {
        return QuantizerTables::AC_STEPS[max(0, min(self::MAX_INDEX, $index))];
    }
}
