<?php

declare(strict_types=1);

namespace Phpromium\Layout\Grid;

use Phpromium\Layout\Box;

final class InheritedTracks
{
    /**
     * @param list<float> $sizes
     * @param array<string,list<int>> $lines
     */
    private function __construct(public readonly array $sizes, public readonly float $gap, public readonly array $lines) {}

    public static function isRequestedBy(Box $box, string $axis): bool
    {
        return ($box->display === 'grid' || $box->display === 'inline-grid') && !$box->isAbsolute
            && str_starts_with($box->style["grid-template-$axis"] ?? '', 'subgrid');
    }

    /** @param array<string,list<int>> $parentLines */
    public static function unsized(int $start, int $span, float $gap, array $parentLines): self
    {
        return new self(array_fill(0, $span, 0.0), $gap, self::selectLines($parentLines, $start, $span));
    }

    /** @param array<string,list<int>> $parentLines */
    public static function of(TrackPositions $tracks, int $start, int $span, ?float $ownGap, float $startEdge, float $endEdge, array $parentLines): self
    {
        $gap = $ownGap ?? ($span > 1 ? $tracks->start($start + 1) - $tracks->start($start) - $tracks->size($start, 1) : 0.0);
        $sizes = [];
        for ($track = $start; $track < $start + $span; $track++) {
            $left = $track === $start ? $tracks->start($track) + $startEdge : self::middle($tracks, $track) + $gap / 2;
            $right = $track === $start + $span - 1 ? $tracks->start($track) + $tracks->size($track, 1) - $endEdge : self::middle($tracks, $track + 1) - $gap / 2;
            $sizes[] = max(0.0, $right - $left);
        }

        return new self($sizes, $gap, self::selectLines($parentLines, $start, $span));
    }

    private static function middle(TrackPositions $tracks, int $track): float
    {
        return ($tracks->start($track - 1) + $tracks->size($track - 1, 1) + $tracks->start($track)) / 2;
    }

    /**
     * @param array<string,list<int>> $lines
     * @return array<string,list<int>>
     */
    private static function selectLines(array $lines, int $start, int $span): array
    {
        $selected = [];
        foreach ($lines as $name => $positions) {
            foreach ($positions as $position) {
                if ($position >= $start && $position <= $start + $span) {
                    $selected[$name][] = $position - $start;
                }
            }
        }

        return $selected;
    }
}
