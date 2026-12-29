<?php

declare(strict_types=1);

namespace Phpromium\Layout\Columns;

final class ColumnBreaker
{
    private const TOLERANCE = 0.01;

    public float $shortage = INF;
    private bool $isOverflowing = false;

    /** @param list<FlowPiece> $pieces */
    public function __construct(private readonly array $pieces, private readonly float $flowHeight) {}

    /** @return list<array{float,float}> where each column starts and ends in the flow */
    public function fill(float $height): array
    {
        $this->shortage = INF;
        $this->isOverflowing = false;
        $columns = [];
        $start = $end = min(0.0, $this->pieces[0]->start ?? 0.0);
        $isFresh = true;
        foreach ($this->pieces as $index => $piece) {
            if ($index > 0 && $piece->isForced) {
                $isFresh = true;
                $columns[] = [$start, $end];
                $start = $end = $piece->start - $piece->margin;
            }
            $excess = $piece->end - $start - $height;
            if ($excess <= self::TOLERANCE) {
                $end = $piece->end;
                $isFresh = false;
                continue;
            }
            $this->shortage = min($this->shortage, $excess);
            if ($piece->isDivisible && $height > 0) {
                [$start, $end] = $this->divide($piece, $height, $start, $columns);
                $isFresh = false;
                continue;
            }
            if (!$isFresh) {
                $columns[] = [$start, $end];
                $start = $piece->start;
                if ($piece->end - $start > $height + self::TOLERANCE) {
                    $this->shortage = min($this->shortage, $piece->end - $start - $height);
                }
            }
            $this->isOverflowing = $this->isOverflowing || $piece->end - $start > $height + self::TOLERANCE;
            $end = $piece->end;
            $isFresh = false;
        }
        $columns[] = [$start, $end];

        return $columns;
    }

    /**
     * @param list<array{float,float}> $columns
     * @return array{float,float}
     */
    private function divide(FlowPiece $piece, float $height, float $start, array &$columns): array
    {
        if ($piece->start - $start >= $height) {
            $columns[] = [$start, $piece->start];
            $start = $piece->start;
        }
        while ($piece->end - $start > $height + self::TOLERANCE) {
            $columns[] = [$start, $start + $height];
            $start += $height;
        }

        return [$start, $piece->end];
    }

    public function balance(int $count): float
    {
        $height = $this->estimate($count);
        while ((count($this->fill($height)) > $count || $this->isOverflowing) && $this->shortage < INF) {
            $height += max($this->shortage, self::TOLERANCE);
        }

        return $height;
    }

    public function contentHeight(): float
    {
        return max($this->flowHeight, $this->pieces === [] ? 0.0 : array_last($this->pieces)->end);
    }

    private function estimate(int $count): float
    {
        $tallest = 0.0;
        $runs = [];
        foreach ($this->pieces as $piece) {
            if ($runs !== [] && $piece->isForced) {
                $runs[array_key_last($runs)][1] = $piece->start;
            }
            if ($runs === [] || $piece->isForced) {
                $runs[] = [$runs === [] ? min(0.0, $piece->start) : $piece->start - $piece->margin, $piece->end, 1];
            }
            $runs[array_key_last($runs)][1] = $piece->end;
            $tallest = $piece->isDivisible ? $tallest : max($tallest, $piece->end - $piece->start);
        }
        if ($runs !== []) {
            $runs[array_key_last($runs)][1] = max($this->flowHeight, $runs[array_key_last($runs)][1]);
        }
        $heightOf = static fn(array $run) => ($run[1] - $run[0]) / $run[2];
        for ($breaks = count($runs); $breaks < $count && $runs !== []; $breaks++) {
            $heights = array_map($heightOf, $runs);
            $runs[array_search(max($heights), $heights, true)][2]++;
        }

        return max($tallest, 0.0, ...array_map($heightOf, $runs));
    }
}
