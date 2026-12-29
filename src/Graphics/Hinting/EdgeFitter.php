<?php

declare(strict_types=1);

namespace Phpromium\Graphics\Hinting;

final class EdgeFitter
{
    private const PIXEL = 64;
    private const THIN_STEM = 96;
    private const SERIF_DISTANCE = 80;
    private const TINY_STEM = 16;

    private ?Edge $anchor = null;

    /** @param list<Edge> $edges */
    private function __construct(private readonly array $edges) {}

    /** @param list<Edge> $edges */
    public static function fit(array $edges): void
    {
        $fitter = new self($edges);
        $fitter->fitZones();
        $fitter->fitStems();
        $fitter->fitRemaining();
    }

    private function fitZones(): void
    {
        foreach ($this->edges as $edge) {
            if ($edge->isDone) {
                continue;
            }
            $base = $edge;
            $other = $edge->link;
            if ($edge->zone === null) {
                if ($other?->zone === null) {
                    continue;
                }
                [$base, $other] = [$other, $edge];
            }
            $base->settle($base->zone);
            if ($other !== null && $other->zone === null) {
                self::follow($base, $other);
            }
            $this->anchor ??= $edge;
        }
    }

    private static function follow(Edge $base, Edge $stem): void
    {
        $stem->settle($base->fitted + $stem->original - $base->original);
    }

    private function fitStems(): void
    {
        foreach ($this->edges as $index => $edge) {
            $other = $edge->link;
            if ($edge->isDone || $other === null) {
                continue;
            }
            if ($other->zone !== null) {
                self::follow($other, $edge);
                continue;
            }
            $width = $other->original - $edge->original;
            if ($width < 0) {
                self::follow($other, $edge);
                continue;
            }
            if ($this->anchor === null) {
                $edge->settle($width < self::THIN_STEM ? self::centerThinStem($edge->original, $width) : FittedZones::roundToPixel($edge->original));
                $this->anchor = $edge;
                self::follow($edge, $other);
                continue;
            }
            $start = $this->anchor->fitted + $edge->original - $this->anchor->original;
            $edge->settle(match (true) {
                $other->isDone => $other->fitted - $width,
                $width < self::THIN_STEM => self::centerThinStem($start, $width),
                default => self::fitWideStem($start, $width),
            });
            $other->settle($edge->fitted + $width);
            $below = $this->edges[$index - 1] ?? null;
            if ($below !== null && $edge->fitted < $below->fitted && abs($other->fitted - $below->fitted) > self::TINY_STEM) {
                $edge->fitted = $below->fitted;
            }
        }
    }

    private static function centerThinStem(int|float $start, int $width): float
    {
        [$above, $below] = $width <= self::PIXEL ? [32, 32] : [38, 26];
        $center = $start + ($width >> 1);
        $pixel = FittedZones::roundToPixel($center);
        $center = abs($center - $pixel + $above) < abs($center - $pixel - $below) ? $pixel - $above : $pixel + $below;

        return $center - $width / 2;
    }

    private static function fitWideStem(int|float $start, int $width): int
    {
        $center = $start + ($width >> 1);
        $byStart = FittedZones::roundToPixel($start);
        $byEnd = FittedZones::roundToPixel($start + $width) - $width;

        return abs($byStart + ($width >> 1) - $center) < abs($byEnd + ($width >> 1) - $center) ? $byStart : $byEnd;
    }

    private function fitRemaining(): void
    {
        foreach ($this->edges as $index => $edge) {
            if ($edge->isDone) {
                continue;
            }
            if ($edge->serif !== null && abs($edge->serif->original - $edge->original) < self::SERIF_DISTANCE) {
                self::follow($edge->serif, $edge);
            } elseif ($this->anchor === null) {
                $edge->settle(FittedZones::roundToPixel($edge->original));
                $this->anchor = $edge;
            } else {
                $edge->settle($this->interpolate($index));
            }
            $below = $this->edges[$index - 1] ?? null;
            if ($below !== null && $edge->fitted < $below->fitted) {
                $edge->fitted = $below->fitted;
            }
            $above = $this->edges[$index + 1] ?? null;
            if ($above !== null && $above->isDone && $edge->fitted > $above->fitted) {
                $edge->fitted = $above->fitted;
            }
        }
    }

    private function interpolate(int $index): int|float
    {
        $edge = $this->edges[$index];
        for ($below = $index - 1; $below >= 0 && !$this->edges[$below]->isDone; $below--);
        for ($above = $index + 1; isset($this->edges[$above]) && !$this->edges[$above]->isDone; $above++);
        $lower = $this->edges[$below] ?? null;
        $upper = $this->edges[$above] ?? null;
        if ($lower === null || $upper === null) {
            return $this->anchor->fitted + ((int) ($edge->original - $this->anchor->original + 16) & ~31);
        }
        if ($upper->original === $lower->original) {
            return $lower->fitted;
        }

        return $lower->fitted + ($edge->original - $lower->original) * ($upper->fitted - $lower->fitted) / ($upper->original - $lower->original);
    }
}
