<?php

declare(strict_types=1);

namespace Phpromium\Layout\Grid;

final class IntrinsicTracks
{
    private const TOLERANCE = 0.001;
    private const CONTENT = [TrackLimit::MinContent, TrackLimit::MaxContent];
    private const LARGEST = [TrackLimit::MaxContent, TrackLimit::Auto, TrackLimit::FitContent];

    /** @var array<int,true> */
    private array $unlimited = [];

    /** @param list<GridTrack> $tracks */
    public function __construct(private array $tracks, private readonly float $gap) {}

    /** @param list<TrackContribution> $contributions */
    public function grow(array $contributions): void
    {
        $rigid = $flexible = [];
        $isSpanned = false;
        foreach ($contributions as $item) {
            if ($this->crossesFlexible($item)) {
                $flexible[] = $item;
                $isSpanned = $isSpanned || $item->span > 1;
            } else {
                $rigid[$item->span][] = $item;
            }
        }
        ksort($rigid);
        foreach ($rigid as $span => $items) {
            if ($span === 1) {
                $this->growSingle($items);
                continue;
            }
            $this->growBases($items, false);
            $this->growLimits($items);
        }
        $isSpanned ? $this->growBases($flexible, true) : $this->growSingle($flexible);
    }

    /** @param list<TrackContribution> $items */
    private function growSingle(array $items): void
    {
        foreach ($items as $item) {
            $track = $this->tracks[$item->start];
            if ($track->isCollapsed) {
                continue;
            }
            $track->base = max($track->base, match ($track->minimum) {
                TrackLimit::Fixed => 0.0,
                TrackLimit::MinContent => $item->minimum,
                TrackLimit::MaxContent => $item->maximum,
                default => $item->minimumFor($this->tracks, $this->gap),
            });
            $limit = match ($track->maximum) {
                TrackLimit::MinContent => $item->minimum,
                TrackLimit::MaxContent, TrackLimit::Auto => $item->maximum,
                TrackLimit::FitContent => min($item->maximum, $track->maximumValue),
                default => null,
            };
            $track->limit = max($track->base, $limit === null ? $track->limit : max($limit, $track->limit === INF ? 0.0 : $track->limit));
        }
    }

    private function crossesFlexible(TrackContribution $item): bool
    {
        for ($index = $item->start; $index < $item->start + $item->span; $index++) {
            if ($this->tracks[$index]->isFlexible()) {
                return true;
            }
        }

        return false;
    }

    /** @param list<TrackContribution> $items */
    private function growBases(array $items, bool $isFlexible): void
    {
        $accepts = static fn(GridTrack $track) => !$track->isCollapsed && $track->isFlexible() === $isFlexible;
        $this->growBase($items, static fn(GridTrack $track) => $accepts($track) && $track->hasIntrinsicMinimum(), fn(TrackContribution $item) => $item->minimumFor($this->tracks, $this->gap));
        $this->growBase($items, static fn(GridTrack $track) => $accepts($track) && in_array($track->minimum, self::CONTENT, true), static fn(TrackContribution $item) => $item->minimum);
        $this->growBase($items, static fn(GridTrack $track) => $accepts($track) && $track->minimum === TrackLimit::MaxContent, static fn(TrackContribution $item) => $item->maximum);
        foreach ($this->tracks as $track) {
            $track->limit = max($track->limit, $track->base);
        }
    }

    /** @param list<TrackContribution> $items */
    private function growBase(array $items, callable $accepts, callable $measure): void
    {
        $increases = [];
        foreach ($items as $item) {
            $affected = array_filter(array_slice($this->tracks, $item->start, $item->span), $accepts);
            if ($affected === []) {
                continue;
            }
            $extra = $measure($item) - $this->gap * ($item->span - 1);
            for ($index = $item->start; $index < $item->start + $item->span; $index++) {
                $extra -= $this->tracks[$index]->base;
            }
            if ($extra <= 0) {
                continue;
            }
            $room = array_map(static fn(GridTrack $track) => $track->limit - $track->base, $affected);
            $beyond = array_filter($affected, static fn(GridTrack $track) => $track->maximum !== TrackLimit::Fixed) ?: $affected;
            $weights = array_map(static fn(GridTrack $track) => $track->isFlexible() ? $track->maximumValue : 1.0, $affected);
            foreach (self::share($extra, $room, $weights, array_keys($beyond)) as $offset => $growth) {
                $increases[$item->start + $offset] = max($increases[$item->start + $offset] ?? 0.0, $growth);
            }
        }
        foreach ($increases as $index => $growth) {
            $this->tracks[$index]->base += $growth;
        }
    }

    /** @param list<TrackContribution> $items */
    private function growLimits(array $items): void
    {
        $this->unlimited = [];
        $this->growLimit($items, static fn(GridTrack $track) => $track->maximum !== TrackLimit::Fixed && $track->maximum !== TrackLimit::FitContent, 'minimum');
        $this->growLimit($items, static fn(GridTrack $track) => in_array($track->maximum, self::LARGEST, true), 'maximum');
    }

    /** @param list<TrackContribution> $items */
    private function growLimit(array $items, callable $accepts, string $contribution): void
    {
        $limits = $unlimited = [];
        foreach ($items as $item) {
            $spanned = array_slice($this->tracks, $item->start, $item->span);
            $affected = array_filter($spanned, static fn(GridTrack $track) => !$track->isCollapsed && $accepts($track));
            if ($affected === []) {
                continue;
            }
            $sizes = array_map(static fn(GridTrack $track) => $track->limit === INF ? $track->base : $track->limit, $spanned);
            $extra = max(0.0, $item->$contribution - $this->gap * ($item->span - 1) - array_sum($sizes));
            $room = $beyond = [];
            foreach ($affected as $offset => $track) {
                $isCapped = $contribution === 'maximum' && $track->maximum === TrackLimit::FitContent;
                $isOpen = $track->limit === INF || isset($this->unlimited[$item->start + $offset]);
                $room[$offset] = $isOpen ? ($isCapped ? max(0.0, $track->maximumValue - $sizes[$offset]) : INF) : 0.0;
                if (!$isCapped) {
                    $beyond[] = $offset;
                }
            }
            $growths = self::share($extra, $room, array_fill_keys(array_keys($affected), 1.0), $beyond);
            foreach ($affected as $offset => $track) {
                $index = $item->start + $offset;
                $limits[$index] = max($limits[$index] ?? 0.0, $sizes[$offset] + ($growths[$offset] ?? 0.0));
            }
        }
        foreach ($limits as $index => $limit) {
            if ($this->tracks[$index]->limit === INF) {
                $unlimited[$index] = true;
            }
            $this->tracks[$index]->limit = $limit;
        }
        $this->unlimited = $unlimited;
    }

    /**
     * @param array<int,float> $room
     * @param array<int,float> $weights
     * @param list<int> $beyond
     * @return array<int,float>
     */
    private static function share(float $extra, array $room, array $weights, array $beyond): array
    {
        $growths = array_fill_keys(array_keys($room), 0.0);
        $open = array_filter($room, static fn(float $space) => $space > 0);
        while ($extra > self::TOLERANCE && $open !== []) {
            $total = array_sum(array_intersect_key($weights, $open));
            $remaining = $extra;
            foreach ($open as $index => $space) {
                $growth = min($space - $growths[$index], $total > 0 ? $remaining * $weights[$index] / $total : $remaining / count($open));
                $growths[$index] += $growth;
                $extra -= $growth;
            }
            $open = array_filter($open, static fn(float $space, int $index) => $space - $growths[$index] > self::TOLERANCE, ARRAY_FILTER_USE_BOTH);
        }
        if ($extra > self::TOLERANCE) {
            foreach ($beyond as $index) {
                $growths[$index] += $extra / count($beyond);
            }
        }

        return $growths;
    }
}
