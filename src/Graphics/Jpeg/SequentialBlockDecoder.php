<?php

declare(strict_types=1);

namespace Phpromium\Graphics\Jpeg;

final class SequentialBlockDecoder implements BlockDecoder
{
    public function restart(): void {}

    public function decode(EntropyReader $reader, Component $component, int|array $block): int|array
    {
        $component->predictor += $reader->readSigned($reader->decode($component->dcTable));
        $table = $component->acTable;
        $fast = $table->fast;
        $order = ZigZag::ORDER;
        $words = $reader->words;
        $position = $reader->position;
        $buffer = $reader->buffer;
        $available = $reader->available;
        $coefficients = null;
        for ($index = 1; $index < 64; $index++) {
            if ($available < 32) {
                $buffer = $buffer << 32 | ($words[$position++] ?? 0);
                $available += 32;
            }
            $entry = $fast[$buffer >> ($available - 10) & 1023];
            if ($entry === 0) {
                $entry = $table->findLong($buffer >> ($available - 16) & 0xffff);
            }
            $available -= $entry >> 8;
            $size = $entry & 15;
            $run = $entry >> 4 & 15;
            if ($size === 0) {
                if ($run < 15) {
                    break;
                }
                $index += 15;
                continue;
            }
            $index += $run;
            $available -= $size;
            $value = $buffer >> $available & (1 << $size) - 1;
            if ($value >> ($size - 1) === 0) {
                $value -= (1 << $size) - 1;
            }
            $coefficients ??= ZigZag::EMPTY_BLOCK;
            $coefficients[$order[$index]] = $value;
        }
        $reader->position = $position;
        $reader->buffer = $buffer;
        $reader->available = $available;
        if ($coefficients === null) {
            return $component->predictor;
        }
        $coefficients[0] = $component->predictor;

        return $coefficients;
    }
}
