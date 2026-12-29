<?php

declare(strict_types=1);

namespace Phpromium\Graphics\Hinting;

final class FittedZones
{
    private const PIXEL = 64;
    private const ROUND_UP_BIAS = 8;
    private const MAXIMUM_OVERSHOOT = 48;
    private const SEARCH_DISTANCE = 1 / 40;
    private const MAXIMUM_SEARCH = 32;

    public readonly float $scale;
    private readonly int $searchDistance;
    /** @var list<array{BlueZone,int,int}> zone with its fitted flat and round heights */
    private readonly array $zones;

    /** @param list<BlueZone> $zones */
    public function __construct(array $zones, float $size, int $unitsPerEm)
    {
        $scale = $size * self::PIXEL / $unitsPerEm;
        foreach ($zones as $zone) {
            if ($zone->isLowercaseHeight) {
                $height = (int) round($zone->round * $scale);
                $fitted = self::roundToPixel($height + self::ROUND_UP_BIAS);
                $scale *= $height > 0 && $fitted > 0 ? $fitted / $height : 1;
            }
        }
        $this->scale = $scale;
        $this->searchDistance = min(self::MAXIMUM_SEARCH, (int) round($unitsPerEm * self::SEARCH_DISTANCE * $scale));
        $fittedZones = [];
        foreach ($zones as $zone) {
            $overshoot = (int) round(($zone->round - $zone->flat) * $scale);
            if (abs($overshoot) <= self::MAXIMUM_OVERSHOOT) {
                $flat = self::roundToPixel((int) round($zone->flat * $scale));
                $fittedZones[] = [$zone, $flat, $flat + ($overshoot <=> 0) * self::fitOvershoot(abs($overshoot))];
            }
        }
        $this->zones = $fittedZones;
    }

    public static function roundToPixel(int|float $position): int
    {
        return (int) floor(($position + 32) / self::PIXEL) * self::PIXEL;
    }

    private static function fitOvershoot(int $overshoot): int
    {
        return $overshoot < 32 ? 0 : ($overshoot < 48 ? 32 : 64);
    }

    public function heightFor(Edge $edge): ?float
    {
        $best = $this->searchDistance;
        $height = null;
        $isTopEdge = $edge->direction === Direction::RIGHT;
        foreach ($this->zones as [$zone, $flat, $round]) {
            if ($zone->isTop !== $isTopEdge) {
                continue;
            }
            $distance = (int) round(abs($edge->position - $zone->flat) * $this->scale);
            if ($distance < $best) {
                $best = $distance;
                $height = $flat;
            }
            if ($edge->isRound && $distance !== 0 && $zone->isTop === $edge->position >= $zone->flat) {
                $distance = (int) round(abs($edge->position - $zone->round) * $this->scale);
                if ($distance < $best) {
                    $best = $distance;
                    $height = $round;
                }
            }
        }

        return $height;
    }
}
