<?php

declare(strict_types=1);

namespace Phpromium\Layout\Grid;

use Phpromium\Layout\Alignment;

final class TrackPositions
{
    public readonly float $total;
    /** @var list<float> */
    private array $starts = [];
    /** @var list<float> */
    private array $ends = [];

    /** @param list<GridTrack> $tracks */
    public function __construct(array $tracks, float $gap, ?float $available, string $alignment)
    {
        $visible = count(array_filter($tracks, static fn(GridTrack $track) => !$track->isCollapsed));
        $this->total = array_sum(array_column($tracks, 'base')) + $gap * max(0, $visible - 1);
        [$position, $spacing] = $available === null || $visible === 0 ? [0.0, 0.0] : Alignment::distribute($alignment, $available - $this->total, $visible);
        foreach ($tracks as $track) {
            $this->starts[] = $position;
            $position += $track->base;
            $this->ends[] = $position;
            $position += $track->isCollapsed ? 0.0 : $gap + $spacing;
        }
    }

    public function start(int $track): float
    {
        return $this->starts[$track];
    }

    /** @return array{float,float} */
    public function range(?int $startLine, ?int $endLine, float $outerStart, float $outerEnd): array
    {
        $count = count($this->starts);
        $start = $startLine === null || $startLine < 0 || $startLine > $count ? null : $this->starts[$startLine] ?? $this->ends[$count - 1] ?? 0.0;
        $end = $endLine === null || $endLine < 0 || $endLine > $count ? null : $this->ends[$endLine - 1] ?? $this->starts[0] ?? 0.0;

        return [$start ?? $outerStart, $end ?? $outerEnd];
    }

    public function size(int $track, int $span): float
    {
        return $this->ends[$track + $span - 1] - $this->starts[$track];
    }
}
