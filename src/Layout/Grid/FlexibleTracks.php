<?php

declare(strict_types=1);

namespace Phpromium\Layout\Grid;

final class FlexibleTracks
{
    private const TOLERANCE = 0.001;

    /** @param list<GridTrack> $tracks */
    public function __construct(private readonly array $tracks, private readonly float $gap) {}

    /** @param list<TrackContribution> $contributions */
    public function expand(?float $available, array $contributions): void
    {
        $flexible = array_filter($this->tracks, static fn(GridTrack $track) => $track->isFlexible() && !$track->isCollapsed);
        if ($flexible === []) {
            return;
        }
        $fraction = $available === null ? $this->contentFraction($flexible, $contributions) : $this->fraction($this->tracks, $available);
        foreach ($flexible as $track) {
            $track->base = max($track->base, $fraction * $track->maximumValue);
        }
    }

    /**
     * @param array<int,GridTrack> $flexible
     * @param list<TrackContribution> $contributions
     */
    private function contentFraction(array $flexible, array $contributions): float
    {
        $fraction = 0.0;
        foreach ($flexible as $track) {
            $fraction = max($fraction, $track->base / max(1.0, $track->maximumValue));
        }
        foreach ($contributions as $item) {
            $fraction = max($fraction, $this->fraction(array_slice($this->tracks, $item->start, $item->span), $item->maximum));
        }

        return $fraction;
    }

    /** @param list<GridTrack> $tracks */
    private function fraction(array $tracks, float $available): float
    {
        $tracks = array_filter($tracks, static fn(GridTrack $track) => !$track->isCollapsed);
        $flexible = array_filter($tracks, static fn(GridTrack $track) => $track->isFlexible());
        $space = $available - $this->gap * (count($tracks) - 1) - array_sum(array_column(array_diff_key($tracks, $flexible), 'base'));
        while ($flexible !== []) {
            $fraction = max(0.0, $space) / max(1.0, array_sum(array_column($flexible, 'maximumValue')));
            $rigid = array_filter($flexible, static fn(GridTrack $track) => $track->base > $fraction * $track->maximumValue + self::TOLERANCE);
            if ($rigid === []) {
                return $fraction;
            }
            $space -= array_sum(array_column($rigid, 'base'));
            $flexible = array_diff_key($flexible, $rigid);
        }

        return 0.0;
    }
}
