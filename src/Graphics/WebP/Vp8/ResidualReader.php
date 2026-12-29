<?php

declare(strict_types=1);

namespace Phpromium\Graphics\WebP\Vp8;

final class ResidualReader
{
    private const LUMA_WITHOUT_DC = 0;
    private const SECOND_ORDER = 1;
    private const CHROMA = 2;
    private const LUMA_WITH_DC = 3;
    private const PROBABILITIES_PER_TYPE = 264;
    private const PROBABILITIES_PER_CONTEXT = 11;
    private const BAND_OFFSETS = [0, 33, 66, 99, 198, 132, 165, 198, 198, 198, 198, 198, 198, 198, 198, 231, 0];
    private const ZIGZAG = [0, 1, 4, 8, 5, 2, 3, 6, 9, 12, 13, 10, 7, 11, 14, 15];
    private const EMPTY_BLOCK = [0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0];
    private const LARGE_CATEGORIES = [
        [173, 148, 140],
        [176, 155, 140, 135],
        [180, 157, 141, 134, 130],
        [254, 254, 243, 230, 196, 177, 153, 140, 133, 130, 129],
    ];
    private const EMPTY_CONTEXT = [0, 0, 0, 0, 0, 0, 0, 0, 0];

    /** @var list<int> */
    private readonly array $probabilities;
    /** @var list<list<int>> */
    private array $above;
    /** @var list<int> */
    private array $left = self::EMPTY_CONTEXT;

    public function __construct(private readonly FrameHeader $header)
    {
        $this->probabilities = $header->coefficientProbabilities;
        $this->above = array_fill(0, $header->macroblocksPerLine, self::EMPTY_CONTEXT);
    }

    public function startRow(): void
    {
        $this->left = self::EMPTY_CONTEXT;
    }

    public function skip(Macroblock $macroblock, int $column): void
    {
        $hasSecondOrder = $macroblock->subblockModes === null;
        $aboveSecondOrder = $hasSecondOrder ? 0 : $this->above[$column][8];
        $leftSecondOrder = $hasSecondOrder ? 0 : $this->left[8];
        $this->above[$column] = $this->left = self::EMPTY_CONTEXT;
        $this->above[$column][8] = $aboveSecondOrder;
        $this->left[8] = $leftSecondOrder;
    }

    /** @return array<int,list<int>> */
    public function read(BoolDecoder $reader, Macroblock $macroblock, int $column): array
    {
        $quantizer = $this->header->quantizers[$macroblock->segment];
        $above = $this->above[$column];
        $left = $this->left;
        $blocks = [];
        $type = self::LUMA_WITH_DC;
        $first = 0;
        $constants = self::EMPTY_BLOCK;
        if ($macroblock->subblockModes === null) {
            $secondOrder = $this->readBlock($reader, self::SECOND_ORDER, $above[8] + $left[8], 0, $quantizer->secondOrderDc, $quantizer->secondOrderAc);
            $above[8] = $left[8] = $secondOrder === null ? 0 : 1;
            $constants = $secondOrder === null ? $constants : ResidualTransform::invertSecondOrder($secondOrder);
            $type = self::LUMA_WITHOUT_DC;
            $first = 1;
        }
        for ($index = 0; $index < 16; $index++) {
            $x = $index & 3;
            $y = $index >> 2;
            $block = $this->readBlock($reader, $type, $above[$x] + $left[$y], $first, $quantizer->lumaDc, $quantizer->lumaAc);
            $above[$x] = $left[$y] = $block === null ? 0 : 1;
            if ($first === 1 && $constants[$index] !== 0) {
                $block ??= self::EMPTY_BLOCK;
                $block[0] = $constants[$index];
            }
            if ($block !== null) {
                $blocks[$index] = $block;
            }
        }
        for ($index = 0; $index < 8; $index++) {
            $plane = 4 + 2 * ($index >> 2);
            $x = $plane + ($index & 1);
            $y = $plane + ($index >> 1 & 1);
            $block = $this->readBlock($reader, self::CHROMA, $above[$x] + $left[$y], 0, $quantizer->chromaDc, $quantizer->chromaAc);
            $above[$x] = $left[$y] = $block === null ? 0 : 1;
            if ($block !== null) {
                $blocks[16 + $index] = $block;
            }
        }
        $this->above[$column] = $above;
        $this->left = $left;

        return $blocks;
    }

    /** @return ?list<int> */
    private function readBlock(BoolDecoder $reader, int $type, int $context, int $index, int $dcStep, int $acStep): ?array
    {
        $probabilities = $this->probabilities;
        $typeOffset = $type * self::PROBABILITIES_PER_TYPE;
        $node = $typeOffset + self::BAND_OFFSETS[$index] + $context * self::PROBABILITIES_PER_CONTEXT;
        if ($reader->read($probabilities[$node]) === 0) {
            return null;
        }
        $block = self::EMPTY_BLOCK;
        while (true) {
            while ($reader->read($probabilities[$node + 1]) === 0) {
                if (++$index === 16) {
                    return $block;
                }
                $node = $typeOffset + self::BAND_OFFSETS[$index];
            }
            if ($reader->read($probabilities[$node + 2]) === 0) {
                $value = 1;
                $context = self::PROBABILITIES_PER_CONTEXT;
            } else {
                $value = $this->readLargeValue($reader, $node);
                $context = 2 * self::PROBABILITIES_PER_CONTEXT;
            }
            $value *= $index === 0 ? $dcStep : $acStep;
            $block[self::ZIGZAG[$index]] = $reader->read(128) === 1 ? -$value : $value;
            if (++$index === 16) {
                return $block;
            }
            $node = $typeOffset + self::BAND_OFFSETS[$index] + $context;
            if ($reader->read($probabilities[$node]) === 0) {
                return $block;
            }
        }
    }

    private function readLargeValue(BoolDecoder $reader, int $node): int
    {
        $probabilities = $this->probabilities;
        if ($reader->read($probabilities[$node + 3]) === 0) {
            return $reader->read($probabilities[$node + 4]) === 0 ? 2 : 3 + $reader->read($probabilities[$node + 5]);
        }
        if ($reader->read($probabilities[$node + 6]) === 0) {
            return $reader->read($probabilities[$node + 7]) === 0
                ? 5 + $reader->read(159)
                : 7 + 2 * $reader->read(165) + $reader->read(145);
        }
        $high = $reader->read($probabilities[$node + 8]);
        $category = 2 * $high + $reader->read($probabilities[$node + 9 + $high]);
        $extra = 0;
        foreach (self::LARGE_CATEGORIES[$category] as $probability) {
            $extra = 2 * $extra + $reader->read($probability);
        }

        return $extra + 3 + (8 << $category);
    }
}
