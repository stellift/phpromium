<?php

declare(strict_types=1);

namespace Phpromium\Layout\Grid;

final class TrackSizer
{
    private const TOLERANCE = 0.001;

    /** @param list<GridTrack> $tracks */
    private function __construct(private readonly array $tracks, private readonly float $gap) {}

    /**
     * @param list<GridTrack> $tracks
     * @param list<TrackContribution> $contributions
     */
    public static function resolve(array $tracks, array $contributions, float $gap, ?float $available, bool $isMinimized, bool $stretches): void
    {
        $sizer = new self($tracks, $gap);
        $sizer->initialize();
        (new IntrinsicTracks($tracks, $gap))->grow($contributions);
        foreach ($tracks as $track) {
            $track->limit = max($track->base, $track->limit === INF && !$track->isFlexible() ? $track->base : $track->limit);
        }
        if ($isMinimized) {
            return;
        }
        $sizer->maximize($available);
        (new FlexibleTracks($tracks, $gap))->expand($available, $contributions);
        if ($stretches && $available !== null) {
            $sizer->stretch($available);
        }
    }

    private function initialize(): void
    {
        foreach ($this->tracks as $track) {
            $track->base = $track->minimum === TrackLimit::Fixed && !$track->isCollapsed ? $track->minimumValue : 0.0;
            $track->limit = match (true) {
                $track->isCollapsed => 0.0,
                $track->maximum === TrackLimit::Fixed => max($track->base, $track->maximumValue),
                default => INF,
            };
        }
    }

    private function free(float $available): float
    {
        $visible = count(array_filter($this->tracks, static fn(GridTrack $track) => !$track->isCollapsed));

        return $available - array_sum(array_column($this->tracks, 'base')) - $this->gap * max(0, $visible - 1);
    }

    private function maximize(?float $available): void
    {
        $growable = array_filter($this->tracks, static fn(GridTrack $track) => !$track->isFlexible() && $track->limit > $track->base);
        if ($available === null) {
            foreach ($growable as $track) {
                $track->base = $track->limit;
            }
            return;
        }
        $free = $this->free($available);
        while ($free > self::TOLERANCE && $growable !== []) {
            $share = $free / count($growable);
            foreach ($growable as $index => $track) {
                $growth = min($share, $track->limit - $track->base);
                $track->base += $growth;
                $free -= $growth;
                if ($track->limit - $track->base <= self::TOLERANCE) {
                    unset($growable[$index]);
                }
            }
        }
    }

    private function stretch(float $available): void
    {
        $free = $this->free($available);
        $automatic = array_filter($this->tracks, static fn(GridTrack $track) => $track->maximum === TrackLimit::Auto && !$track->isCollapsed);
        if ($free <= 0 || $automatic === []) {
            return;
        }
        foreach ($automatic as $track) {
            $track->base += $free / count($automatic);
        }
    }
}
