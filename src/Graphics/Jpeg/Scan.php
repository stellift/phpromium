<?php

declare(strict_types=1);

namespace Phpromium\Graphics\Jpeg;

use Closure;
use RuntimeException;

final class Scan
{
    /** @param list<Component> $components */
    public function __construct(
        private readonly Frame $frame,
        private readonly array $components,
        private readonly BlockDecoder $decoder,
        private readonly int $restartInterval,
    ) {}

    /** @param ?Closure(int):void $onMcuRow */
    public function run(string $data, ?Closure $onMcuRow = null): void
    {
        $segments = $this->restartInterval > 0 ? preg_split('/\xff+[\xd0-\xd7]/', $data) : [$data];
        $isInterleaved = count($this->components) > 1;
        $mcusPerLine = $isInterleaved ? $this->frame->mcusPerLine : $this->components[0]->blocksPerLine;
        $mcuRows = $isInterleaved ? $this->frame->mcuRows : $this->components[0]->blocksPerColumn;
        $untilRestart = 0;
        $segment = 0;
        $reader = new EntropyReader('');
        for ($mcuRow = 0; $mcuRow < $mcuRows; $mcuRow++) {
            for ($mcuColumn = 0; $mcuColumn < $mcusPerLine; $mcuColumn++) {
                if ($untilRestart-- === 0) {
                    $reader = new EntropyReader($segments[$segment++] ?? '');
                    $untilRestart = $this->restartInterval - 1;
                    $this->restart();
                }
                if ($isInterleaved) {
                    $this->decodeMcu($reader, $mcuRow, $mcuColumn);
                } else {
                    $this->decodeBlock($reader, $this->components[0], $mcuRow * $this->components[0]->storedBlocksPerLine + $mcuColumn);
                }
            }
            if ($reader->isExhausted() && !isset($segments[$segment])) {
                return;
            }
            if ($onMcuRow !== null) {
                $onMcuRow($mcuRow);
            }
        }
    }

    private function restart(): void
    {
        foreach ($this->components as $component) {
            $component->predictor = 0;
        }
        $this->decoder->restart();
    }

    private function decodeMcu(EntropyReader $reader, int $mcuRow, int $mcuColumn): void
    {
        foreach ($this->components as $component) {
            $horizontal = $component->horizontalSampling;
            for ($vertical = 0; $vertical < $component->verticalSampling; $vertical++) {
                $first = ($mcuRow * $component->verticalSampling + $vertical) * $component->storedBlocksPerLine + $mcuColumn * $horizontal;
                for ($index = $first; $index < $first + $horizontal; $index++) {
                    $this->decodeBlock($reader, $component, $index);
                }
            }
        }
    }

    private function decodeBlock(EntropyReader $reader, Component $component, int $index): void
    {
        $block = $component->blocks[$index] ?? 0;
        $component->blocks[$index] = 0;
        $component->blocks[$index] = $this->decoder->decode($reader, $component, $block);
    }

    /** @return array{string,int} */
    public static function readEntropyCodedData(string $data, int $offset): array
    {
        $isFound = preg_match('/\xff+[^\x00\xd0-\xd7\xff]/', $data, $match, PREG_OFFSET_CAPTURE, $offset);
        if ($isFound === false) {
            throw new RuntimeException('Corrupt JPEG');
        }
        $end = $isFound === 1 ? $match[0][1] : strlen($data);

        return [substr($data, $offset, $end - $offset), $end];
    }
}
