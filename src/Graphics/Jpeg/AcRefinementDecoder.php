<?php

declare(strict_types=1);

namespace Phpromium\Graphics\Jpeg;

final class AcRefinementDecoder implements BlockDecoder
{
    private int $remainingEmptyBlocks = 0;
    private readonly int $step;

    public function __construct(private readonly int $start, private readonly int $end, int $shift)
    {
        $this->step = 1 << $shift;
    }

    public function restart(): void
    {
        $this->remainingEmptyBlocks = 0;
    }

    public function decode(EntropyReader $reader, Component $component, int|array $block): int|array
    {
        if (is_int($block)) {
            if ($this->remainingEmptyBlocks > 0) {
                $this->remainingEmptyBlocks--;

                return $block;
            }
            $constant = $block;
            $block = ZigZag::EMPTY_BLOCK;
            $block[0] = $constant;
        }
        $index = $this->start;
        while ($this->remainingEmptyBlocks === 0 && $index <= $this->end) {
            $symbol = $reader->decode($component->acTable);
            $run = $symbol >> 4;
            $value = 0;
            if (($symbol & 15) !== 0) {
                $value = $reader->read(1) === 1 ? $this->step : -$this->step;
            } elseif ($run < 15) {
                $this->remainingEmptyBlocks = (1 << $run) + $reader->read($run);
                break;
            }
            $index = $this->refine($reader, $block, $index, $run);
            if ($value !== 0 && $index <= $this->end) {
                $block[ZigZag::ORDER[$index]] = $value;
            }
            $index++;
        }
        if ($this->remainingEmptyBlocks > 0) {
            $this->refine($reader, $block, $index, 64);
            $this->remainingEmptyBlocks--;
        }

        return $block;
    }

    /** @param list<int> $block */
    private function refine(EntropyReader $reader, array &$block, int $index, int $zerosToSkip): int
    {
        for (; $index <= $this->end; $index++) {
            $position = ZigZag::ORDER[$index];
            $coefficient = $block[$position];
            if ($coefficient === 0) {
                if ($zerosToSkip-- === 0) {
                    break;
                }
            } elseif ($reader->read(1) === 1 && (abs($coefficient) & $this->step) === 0) {
                $block[$position] += $coefficient > 0 ? $this->step : -$this->step;
            }
        }

        return $index;
    }
}
