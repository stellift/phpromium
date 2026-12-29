<?php

declare(strict_types=1);

namespace Phpromium\Graphics\Jpeg;

use Phpromium\Graphics\SampleRow;

final class ImageBuilder
{
    private const MID_GRAY = 128;

    /** @var list<string> */
    public array $rows = [];
    public readonly int $width;
    public readonly int $height;
    private readonly InverseDct $transform;
    private readonly ColorConverter $converter;
    /** @var list<list<float>> */
    private array $scaledQuantizations = [];
    /** @var list<array<int,int>> */
    private array $planes = [];

    /** @param array<int,list<int>> $quantizations */
    public function __construct(private readonly Frame $frame, private readonly array $quantizations, ColorModel $colorModel, private readonly int $blockSize)
    {
        $this->transform = $blockSize === 8 ? new FullInverseDct() : new ReducedInverseDct($blockSize);
        $this->converter = new ColorConverter($colorModel);
        $this->width = intdiv($frame->width * $blockSize + 7, 8);
        $this->height = intdiv($frame->height * $blockSize + 7, 8);
        foreach ($frame->components as $component) {
            $this->scaledQuantizations[] = $this->transform->scaleQuantization($quantizations[$component->quantizationId]);
            $this->planes[] = array_fill(0, $component->storedBlocksPerLine * $component->verticalSampling * $blockSize ** 2, self::MID_GRAY);
        }
    }

    public function addMcuRow(int $mcuRow): void
    {
        foreach ($this->frame->components as $index => $component) {
            $this->renderPlane($component, $index, $mcuRow);
        }
        $rowsPerMcu = $this->frame->maxVerticalSampling * $this->blockSize;
        $count = min($rowsPerMcu, $this->height - $mcuRow * $rowsPerMcu);
        for ($y = 0; $y < $count; $y++) {
            $this->rows[] = $this->converter->convert($this->sampleRows($y), $this->width);
        }
    }

    private function renderPlane(Component $component, int $index, int $mcuRow): void
    {
        $size = $this->blockSize;
        $stride = $component->storedBlocksPerLine * $size;
        $quantization = $this->scaledQuantizations[$index];
        $constantStep = $this->quantizations[$component->quantizationId][0] / 8;
        $plane = $this->planes[$index];
        $this->planes[$index] = [];
        $block = $mcuRow * $component->verticalSampling * $component->storedBlocksPerLine;
        for ($blockRow = 0; $blockRow < $component->verticalSampling; $blockRow++) {
            $offset = $blockRow * $size * $stride;
            for ($end = $block + $component->storedBlocksPerLine; $block < $end; $block++, $offset += $size) {
                $coefficients = $component->blocks[$block] ?? 0;
                unset($component->blocks[$block]);
                if (is_int($coefficients)) {
                    self::fill($plane, $offset, $stride, $size, max(0, min(255, (int) ($coefficients * $constantStep + self::MID_GRAY + 0.5))));
                } else {
                    $this->transform->transform($coefficients, $quantization, $plane, $offset, $stride);
                }
            }
        }
        $this->planes[$index] = $plane;
    }

    /** @param array<int,int> $plane */
    private static function fill(array &$plane, int $offset, int $stride, int $size, int $level): void
    {
        for ($row = 0; $row < $size; $row++, $offset += $stride) {
            for ($column = 0; $column < $size; $column++) {
                $plane[$offset + $column] = $level;
            }
        }
    }

    /** @return list<SampleRow> */
    private function sampleRows(int $y): array
    {
        $rows = [];
        foreach ($this->frame->components as $index => $component) {
            $line = intdiv($y * $component->verticalSampling, $this->frame->maxVerticalSampling);
            $rows[] = SampleRow::create(
                $this->planes[$index],
                $line * $component->storedBlocksPerLine * $this->blockSize,
                $component->horizontalSampling,
                $this->frame->maxHorizontalSampling,
                $this->width,
            );
        }

        return $rows;
    }
}
