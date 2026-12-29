<?php

declare(strict_types=1);

namespace Phpromium\Layout\Grid;

use Phpromium\Layout\Box;

final class TrackContribution
{
    public function __construct(
        public readonly int $start,
        public readonly int $span,
        public readonly float $automaticMinimum,
        public readonly float $minimum,
        public readonly float $maximum,
        private readonly ?float $floor = null,
    ) {}

    public static function ofItem(Box $box, int $start, int $span, string $dimension, float $minimum, float $maximum, float $margins, float $edges): self
    {
        $specified = $box->style[$dimension] ?? 'auto';
        if ($specified !== 'auto' && !str_contains($specified, '%')) {
            return new self($start, $span, $minimum, $minimum, $maximum);
        }
        if (($box->style["min-$dimension"] ?? 'auto') !== 'auto') {
            $limit = $box->borderBoxLength("min-$dimension", null, $edges) ?? 0.0;
            return new self($start, $span, $margins + max($edges, $limit), $minimum, $maximum);
        }

        return $box->isScrollContainer()
            ? new self($start, $span, $margins + $edges, $minimum, $maximum)
            : new self($start, $span, $minimum, $minimum, $maximum, $margins + $edges);
    }

    /** @param list<GridTrack> $tracks */
    public function minimumFor(array $tracks, float $gap): float
    {
        if ($this->floor === null) {
            return $this->automaticMinimum;
        }
        $largest = $gap * ($this->span - 1);
        $hasAutomatic = false;
        for ($index = $this->start; $index < $this->start + $this->span; $index++) {
            $track = $tracks[$index];
            if ($this->span > 1 && $track->isFlexible()) {
                return $this->floor;
            }
            $hasAutomatic = $hasAutomatic || $track->minimum === TrackLimit::Auto;
            $largest += $track->maximum === TrackLimit::Fixed ? $track->maximumValue : INF;
        }

        return $hasAutomatic ? max($this->floor, min($this->automaticMinimum, $largest)) : $this->floor;
    }

    /**
     * @param list<self> $contributions
     * @return list<self>
     */
    public static function fromSubgrid(array $contributions, int $start, int $span, float $startEdge, float $endEdge, float $gapDifference): array
    {
        $edges = $span === 1 ? [[$start, $startEdge + $endEdge]] : [[$start, $startEdge], [$start + $span - 1, $endEdge]];

        $edges = array_filter($edges, static fn(array $edge) => $edge[1] > 0);

        return array_merge(array_map(static fn(array $edge) => new self($edge[0], 1, $edge[1], $edge[1], $edge[1]), $edges), array_map(static function (self $item) use ($start, $span, $startEdge, $endEdge, $gapDifference): self {
            $extra = ($item->start === 0 ? $startEdge : $gapDifference / 2)
                + ($item->start + $item->span >= $span ? $endEdge : $gapDifference / 2);

            return new self(
                $start + $item->start,
                $item->span,
                $item->automaticMinimum + $extra,
                $item->minimum + $extra,
                $item->maximum + $extra,
                $item->floor === null ? null : $item->floor + $extra,
            );
        }, $contributions));
    }
}
