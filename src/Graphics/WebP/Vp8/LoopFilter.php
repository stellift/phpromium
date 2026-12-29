<?php

declare(strict_types=1);

namespace Phpromium\Graphics\WebP\Vp8;

final class LoopFilter
{
    private const MACROBLOCK_EDGE_BONUS = 4;

    public function __construct(private readonly FilterSettings $settings, private readonly Plane $luma, private readonly Plane $blue, private readonly Plane $red) {}

    /** @param list<Macroblock> $macroblocks */
    public function run(array $macroblocks, int $macroblocksPerLine): void
    {
        if ($this->settings->level === 0) {
            return;
        }
        foreach ($macroblocks as $index => $macroblock) {
            $level = $this->settings->levelFor($macroblock);
            if ($level === 0) {
                continue;
            }
            $column = $index % $macroblocksPerLine;
            $row = intdiv($index, $macroblocksPerLine);
            $hasInnerEdges = $macroblock->hasCoefficients || $macroblock->subblockModes !== null;
            $this->filterPlane($this->luma, 16, $column, $row, $level, $hasInnerEdges);
            if (!$this->settings->isSimple) {
                $this->filterPlane($this->blue, 8, $column, $row, $level, $hasInnerEdges);
                $this->filterPlane($this->red, 8, $column, $row, $level, $hasInnerEdges);
            }
        }
    }

    private function filterPlane(Plane $plane, int $size, int $column, int $row, int $level, bool $hasInnerEdges): void
    {
        $offset = $plane->offset($column * $size, $row * $size);
        $stride = $plane->stride;
        $interior = $this->settings->interiorLimit($level);
        $edgeLimit = 2 * $level + $interior;
        $threshold = $level >= 40 ? 2 : ($level >= 15 ? 1 : 0);
        foreach ([[$column > 0, 1, $stride], [$row > 0, $stride, 1]] as [$hasOuterEdge, $across, $along]) {
            if ($hasOuterEdge) {
                $this->filterEdge($plane->samples, $offset, $across, $along, $size, $edgeLimit + self::MACROBLOCK_EDGE_BONUS, $interior, $threshold, true);
            }
            for ($inner = 4; $hasInnerEdges && $inner < $size; $inner += 4) {
                $this->filterEdge($plane->samples, $offset + $inner * $across, $across, $along, $size, $edgeLimit, $interior, $threshold, false);
            }
        }
    }

    /** @param array<int,int> $samples */
    private function filterEdge(array &$samples, int $offset, int $across, int $along, int $length, int $edgeLimit, int $interior, int $threshold, bool $isOuter): void
    {
        $edgeLimit = 2 * $edgeLimit + 1;
        $isSimple = $this->settings->isSimple;
        for ($end = $offset + $length * $along; $offset < $end; $offset += $along) {
            $p1 = $samples[$offset - 2 * $across];
            $p0 = $samples[$offset - $across];
            $q0 = $samples[$offset];
            $q1 = $samples[$offset + $across];
            if (4 * abs($p0 - $q0) + abs($p1 - $q1) > $edgeLimit) {
                continue;
            }
            $isSharp = $isSimple;
            if (!$isSimple) {
                $p2 = $samples[$offset - 3 * $across];
                $q2 = $samples[$offset + 2 * $across];
                $innerLeft = abs($p1 - $p0);
                $innerRight = abs($q1 - $q0);
                if (
                    $innerLeft > $interior || $innerRight > $interior
                    || abs($p2 - $p1) > $interior || abs($q2 - $q1) > $interior
                    || abs($samples[$offset - 4 * $across] - $p2) > $interior || abs($samples[$offset + 3 * $across] - $q2) > $interior
                ) {
                    continue;
                }
                $isSharp = $innerLeft > $threshold || $innerRight > $threshold;
            }
            $step = 3 * ($q0 - $p0);
            if ($isSharp || $isOuter) {
                $outerStep = $p1 - $q1;
                $step += $outerStep < -128 ? -128 : ($outerStep > 127 ? 127 : $outerStep);
            }
            $step = $step < -128 ? -128 : ($step > 127 ? 127 : $step);
            if ($isOuter && !$isSharp) {
                $adjustment = 27 * $step + 63 >> 7;
                $samples[$offset - $across] = max(0, min(255, $p0 + $adjustment));
                $samples[$offset] = max(0, min(255, $q0 - $adjustment));
                $adjustment = 18 * $step + 63 >> 7;
                $samples[$offset - 2 * $across] = max(0, min(255, $p1 + $adjustment));
                $samples[$offset + $across] = max(0, min(255, $q1 - $adjustment));
                $adjustment = 9 * $step + 63 >> 7;
                $samples[$offset - 3 * $across] = max(0, min(255, $p2 + $adjustment));
                $samples[$offset + 2 * $across] = max(0, min(255, $q2 - $adjustment));
                continue;
            }
            $rightStep = min(15, $step + 4 >> 3);
            $samples[$offset - $across] = max(0, min(255, $p0 + ($step + 3 >> 3)));
            $samples[$offset] = max(0, min(255, $q0 - $rightStep));
            if (!$isSharp) {
                $adjustment = $rightStep + 1 >> 1;
                $samples[$offset - 2 * $across] = max(0, min(255, $p1 + $adjustment));
                $samples[$offset + $across] = max(0, min(255, $q1 - $adjustment));
            }
        }
    }
}
