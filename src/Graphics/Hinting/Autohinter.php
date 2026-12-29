<?php

declare(strict_types=1);

namespace Phpromium\Graphics\Hinting;

use Closure;

final class Autohinter
{
    private const PIXEL = 64;
    private const DEFAULT_STEM_WIDTH = 50 / 2048;
    private const MERGED_STEM_SHARE = 5;
    private const WIDTH_TOLERANCE = 100;

    /** @var list<BlueZone> */
    private readonly array $zones;
    private readonly int $stemWidth;
    /** @var array<string,FittedZones> */
    private array $fitted = [];

    /** @param Closure(int): list<list<array{int|float,int|float,bool}>> $contoursOf outline of a codepoint */
    public function __construct(Closure $contoursOf, private readonly int $unitsPerEm)
    {
        $this->zones = BlueZoneFinder::find($contoursOf, $unitsPerEm);
        $this->stemWidth = $this->measureStem($contoursOf(ord('o')));
    }

    /** @param list<list<array{int|float,int|float,bool}>> $contours */
    private function measureStem(array $contours): int
    {
        $widths = [];
        foreach (SegmentFinder::find(new OutlinePoints($contours, $this->unitsPerEm), $this->unitsPerEm, 0) as $segment) {
            if ($segment->link !== null && $segment->direction === Direction::LEFT) {
                $widths[] = $segment->link->position - $segment->position;
            }
        }
        sort($widths);
        $near = array_filter($widths, fn(int $width) => $width - $widths[0] < $this->unitsPerEm / self::WIDTH_TOLERANCE);

        return $near === [] ? (int) ($this->unitsPerEm * self::DEFAULT_STEM_WIDTH) : intdiv(array_sum($near), count($near));
    }

    /**
     * @param list<list<array{int|float,int|float,bool}>> $contours
     * @return list<list<array{int|float,int|float,bool}>>
     */
    public function hint(array $contours, float $size): array
    {
        $zones = $this->fitted[(string) $size] ??= new FittedZones($this->zones, $size, $this->unitsPerEm);
        $points = new OutlinePoints($contours, $this->unitsPerEm);
        $segments = SegmentFinder::find($points, $this->unitsPerEm, $this->stemWidth);
        $edges = EdgeBuilder::build($segments, $zones, $this->stemWidth / self::MERGED_STEM_SHARE);
        EdgeFitter::fit($edges);
        $heights = PointAligner::align($points, $edges, $zones->scale);
        $unit = $this->unitsPerEm / ($size * self::PIXEL);
        $hinted = [];
        $point = 0;
        foreach ($contours as $contour) {
            foreach (count($contour) < 2 ? [] : $contour as $index => $position) {
                $contour[$index][1] = $heights[$point++] * $unit;
            }
            $hinted[] = $contour;
        }

        return $hinted;
    }
}
