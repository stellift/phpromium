<?php

declare(strict_types=1);

namespace Phpromium\Graphics\Jpeg;

final class AcFirstDecoder implements BlockDecoder
{
    private int $remainingEmptyBlocks = 0;

    public function __construct(private readonly int $start, private readonly int $end, private readonly int $shift) {}

    public function restart(): void
    {
        $this->remainingEmptyBlocks = 0;
    }

    public function decode(EntropyReader $reader, Component $component, int|array $block): int|array
    {
        if ($this->remainingEmptyBlocks > 0) {
            $this->remainingEmptyBlocks--;

            return $block;
        }
        for ($index = $this->start; $index <= $this->end; $index++) {
            $symbol = $reader->decode($component->acTable);
            $run = $symbol >> 4;
            $size = $symbol & 15;
            if ($size !== 0) {
                $index += $run;
                if (is_int($block)) {
                    $constant = $block;
                    $block = ZigZag::EMPTY_BLOCK;
                    $block[0] = $constant;
                }
                $block[ZigZag::ORDER[$index]] = $reader->readSigned($size) * (1 << $this->shift);
            } elseif ($run === 15) {
                $index += 15;
            } else {
                $this->remainingEmptyBlocks = (1 << $run) - 1 + $reader->read($run);
                break;
            }
        }

        return $block;
    }
}
