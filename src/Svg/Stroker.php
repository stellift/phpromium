<?php

declare(strict_types=1);

namespace Phpromium\Svg;

final class Stroker
{
    private const NEGLIGIBLE_LENGTH = 1e-6;
    private const TOLERANCE = 0.02;
    private const SMOOTH_TURN = 0.99;

    /** @var list<list<array{float,float}>> */
    private array $contours = [];
    private readonly float $radius;

    private function __construct(private readonly StrokeStyle $style)
    {
        $this->radius = $style->width / 2;
    }

    /**
     * @param list<Subpath> $subpaths
     * @return list<list<array{float,float}>>
     */
    public static function outline(array $subpaths, StrokeStyle $style): array
    {
        if ($style->dashes !== []) {
            $subpaths = Dasher::split($subpaths, $style->dashes, $style->dashOffset);
        }
        $stroker = new self($style);
        foreach ($subpaths as $subpath) {
            $stroker->addSubpath($subpath);
        }

        return $stroker->contours;
    }

    private function addSubpath(Subpath $subpath): void
    {
        $points = self::withoutRepeatedPoints($subpath);
        $count = count($points);
        if ($count === 1) {
            $this->addDot($points[0]);

            return;
        }
        $segmentCount = $subpath->isClosed && $count > 2 ? $count : $count - 1;
        $directions = [];
        for ($index = 0; $index < $segmentCount; $index++) {
            [$x0, $y0] = $points[$index];
            [$x1, $y1] = $points[($index + 1) % $count];
            $length = hypot($x1 - $x0, $y1 - $y0);
            $directions[] = [($x1 - $x0) / $length, ($y1 - $y0) / $length];
        }
        foreach ($directions as $index => $direction) {
            $this->addSegment($points[$index], $points[($index + 1) % $count], $direction);
        }
        for ($index = 1; $index < $segmentCount; $index++) {
            $this->addJoin($points[$index], $directions[$index - 1], $directions[$index]);
        }
        if ($segmentCount === $count) {
            $this->addJoin($points[0], $directions[$count - 1], $directions[0]);
        } else {
            $this->addCap($points[0], [-$directions[0][0], -$directions[0][1]]);
            $this->addCap($points[$count - 1], $directions[$segmentCount - 1]);
        }
    }

    /** @return list<array{float,float}> */
    private static function withoutRepeatedPoints(Subpath $subpath): array
    {
        $points = [];
        foreach ($subpath->points as $point) {
            $previous = array_last($points);
            if ($previous === null || hypot($point[0] - $previous[0], $point[1] - $previous[1]) > self::NEGLIGIBLE_LENGTH) {
                $points[] = $point;
            }
        }
        $last = array_last($points);
        if ($subpath->isClosed && count($points) > 1 && hypot($points[0][0] - $last[0], $points[0][1] - $last[1]) <= self::NEGLIGIBLE_LENGTH) {
            array_pop($points);
        }

        return $points;
    }

    /** @param array{float,float} $point */
    private function addDot(array $point): void
    {
        if ($this->style->cap === 'round') {
            $this->addCircle($point);
        } elseif ($this->style->cap === 'square') {
            $this->addSegment([$point[0] - $this->radius, $point[1]], [$point[0] + $this->radius, $point[1]], [1.0, 0.0]);
        }
    }

    /**
     * @param array{float,float} $from
     * @param array{float,float} $to
     * @param array{float,float} $direction
     */
    private function addSegment(array $from, array $to, array $direction): void
    {
        $offsetX = -$direction[1] * $this->radius;
        $offsetY = $direction[0] * $this->radius;
        $this->addPolygon([
            [$from[0] + $offsetX, $from[1] + $offsetY],
            [$from[0] - $offsetX, $from[1] - $offsetY],
            [$to[0] - $offsetX, $to[1] - $offsetY],
            [$to[0] + $offsetX, $to[1] + $offsetY],
        ]);
    }

    /**
     * @param array{float,float} $point
     * @param array{float,float} $incoming
     * @param array{float,float} $outgoing
     */
    private function addJoin(array $point, array $incoming, array $outgoing): void
    {
        $cosine = $incoming[0] * $outgoing[0] + $incoming[1] * $outgoing[1];
        if ($this->style->join === 'round' && $cosine < self::SMOOTH_TURN) {
            $this->addCircle($point);

            return;
        }
        $side = $incoming[0] * $outgoing[1] - $incoming[1] * $outgoing[0] > 0 ? -$this->radius : $this->radius;
        $before = [$point[0] - $incoming[1] * $side, $point[1] + $incoming[0] * $side];
        $after = [$point[0] - $outgoing[1] * $side, $point[1] + $outgoing[0] * $side];
        $halfAngleSineSquared = (1 + $cosine) / 2;
        $reachesTip = $this->style->join === 'miter' && $halfAngleSineSquared * $this->style->miterLimit ** 2 >= 1;
        if (!$reachesTip) {
            $this->addPolygon([$point, $before, $after]);

            return;
        }
        $middleX = ($before[0] + $after[0]) / 2 - $point[0];
        $middleY = ($before[1] + $after[1]) / 2 - $point[1];
        $this->addPolygon([
            $point,
            $before,
            [$point[0] + $middleX / $halfAngleSineSquared, $point[1] + $middleY / $halfAngleSineSquared],
            $after,
        ]);
    }

    /**
     * @param array{float,float} $point
     * @param array{float,float} $direction
     */
    private function addCap(array $point, array $direction): void
    {
        if ($this->style->cap === 'round') {
            $this->addCircle($point);
        } elseif ($this->style->cap === 'square') {
            $end = [$point[0] + $direction[0] * $this->radius, $point[1] + $direction[1] * $this->radius];
            $this->addSegment($point, $end, $direction);
        }
    }

    /** @param array{float,float} $center */
    private function addCircle(array $center): void
    {
        $steps = 8 * (int) max(1, ceil(M_PI / acos(1 - min(1, self::TOLERANCE / max(self::TOLERANCE, $this->radius))) / 8));
        $points = [];
        for ($step = 0; $step < $steps; $step++) {
            $angle = 2 * M_PI * $step / $steps;
            $points[] = [$center[0] + cos($angle) * $this->radius, $center[1] + sin($angle) * $this->radius];
        }
        $this->addPolygon($points);
    }

    /** @param list<array{float,float}> $points */
    private function addPolygon(array $points): void
    {
        $this->contours[] = Contours::signedArea($points) < 0 ? array_reverse($points) : $points;
    }
}
