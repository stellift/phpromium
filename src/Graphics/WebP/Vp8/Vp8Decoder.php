<?php

declare(strict_types=1);

namespace Phpromium\Graphics\WebP\Vp8;

use Phpromium\Graphics\SampleRow;
use Phpromium\Graphics\YuvConverter;

final class Vp8Decoder
{
    private readonly FrameHeader $header;
    private readonly Plane $luma;
    private readonly Plane $blue;
    private readonly Plane $red;

    private function __construct(string $data)
    {
        $this->header = new FrameHeader($data);
        $columns = $this->header->macroblocksPerLine;
        $rows = $this->header->macroblockRows;
        $this->luma = new Plane(16 * $columns, 16 * $rows);
        $this->blue = new Plane(8 * $columns, 8 * $rows);
        $this->red = new Plane(8 * $columns, 8 * $rows);
    }

    /** @return list<string> */
    public static function decode(string $data): array
    {
        $decoder = new self($data);
        $macroblocks = $decoder->reconstruct();
        (new LoopFilter($decoder->header->filter, $decoder->luma, $decoder->blue, $decoder->red))->run($macroblocks, $decoder->header->macroblocksPerLine);

        return $decoder->rows();
    }

    /** @return list<Macroblock> */
    private function reconstruct(): array
    {
        $header = $this->header;
        $modes = new ModeReader($header);
        $residuals = new ResidualReader($header);
        $macroblocks = [];
        for ($row = 0; $row < $header->macroblockRows; $row++) {
            $modes->startRow();
            $residuals->startRow();
            $partition = $header->partitions[$row & count($header->partitions) - 1];
            for ($column = 0; $column < $header->macroblocksPerLine; $column++) {
                $macroblock = $macroblocks[] = $modes->read($column);
                $blocks = [];
                if ($macroblock->isSkipped) {
                    $residuals->skip($macroblock, $column);
                } else {
                    $blocks = $residuals->read($partition, $macroblock, $column);
                    $macroblock->hasCoefficients = $blocks !== [];
                }
                $this->reconstructLuma($macroblock, $blocks, $column, $row);
                $this->reconstructChroma($this->blue, $macroblock, $blocks, 16, $column, $row);
                $this->reconstructChroma($this->red, $macroblock, $blocks, 20, $column, $row);
            }
        }

        return $macroblocks;
    }

    /** @param array<int,list<int>> $blocks */
    private function reconstructLuma(Macroblock $macroblock, array $blocks, int $column, int $row): void
    {
        $samples = &$this->luma->samples;
        $stride = $this->luma->stride;
        $origin = $this->luma->offset(16 * $column, 16 * $row);
        if ($macroblock->subblockModes === null) {
            BlockPredictor::predict($samples, $origin, $stride, 16, $macroblock->lumaMode, $row > 0, $column > 0);
        }
        $cornerRight = $macroblock->subblockModes === null ? [] : $this->aboveRight($origin, $column, $row);
        for ($index = 0; $index < 16; $index++) {
            $offset = $origin + ($index >> 2) * 4 * $stride + ($index & 3) * 4;
            if ($macroblock->subblockModes !== null) {
                $above = $offset - $stride + 4;
                $aboveRight = ($index & 3) === 3 ? $cornerRight : [$samples[$above], $samples[$above + 1], $samples[$above + 2], $samples[$above + 3]];
                SubblockPredictor::predict($samples, $offset, $stride, $macroblock->subblockModes[$index], $aboveRight);
            }
            if (isset($blocks[$index])) {
                ResidualTransform::add($blocks[$index], $samples, $offset, $stride);
            }
        }
    }

    /** @return array{int,int,int,int} */
    private function aboveRight(int $origin, int $column, int $row): array
    {
        $above = $origin - $this->luma->stride + 16;
        if ($row > 0 && $column < $this->header->macroblocksPerLine - 1) {
            return array_slice($this->luma->samples, $above, 4);
        }

        return array_fill(0, 4, $this->luma->samples[$above - 1]);
    }

    /** @param array<int,list<int>> $blocks */
    private function reconstructChroma(Plane $plane, Macroblock $macroblock, array $blocks, int $firstBlock, int $column, int $row): void
    {
        $origin = $plane->offset(8 * $column, 8 * $row);
        BlockPredictor::predict($plane->samples, $origin, $plane->stride, 8, $macroblock->chromaMode, $row > 0, $column > 0);
        for ($index = 0; $index < 4; $index++) {
            if (isset($blocks[$firstBlock + $index])) {
                ResidualTransform::add($blocks[$firstBlock + $index], $plane->samples, $origin + ($index >> 1) * 4 * $plane->stride + ($index & 1) * 4, $plane->stride);
            }
        }
    }

    /** @return list<string> */
    private function rows(): array
    {
        $converter = YuvConverter::videoRange();
        $rows = [];
        for ($y = 0; $y < $this->header->height; $y++) {
            $rows[] = $converter->convert(
                new SampleRow($this->luma->samples, $this->luma->offset(0, $y), 0),
                new SampleRow($this->blue->samples, $this->blue->offset(0, $y >> 1), 1),
                new SampleRow($this->red->samples, $this->red->offset(0, $y >> 1), 1),
                $this->header->width,
            );
        }

        return $rows;
    }
}
