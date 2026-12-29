<?php

declare(strict_types=1);

namespace Phpromium\Graphics\Hinting;

use Closure;

final class BlueZoneFinder
{
    private const ZONES = [
        ['THEZOCQS', true, false],
        ['HEZLOCUS', false, false],
        ['fijkdbh', true, false],
        ['uvxwzoesc', true, true],
        ['nrxzoesc', false, false],
        ['pqgjy', false, false],
    ];
    private const NEAR_DISTANCE = 5;
    private const SLOPE = 20;
    private const FLATNESS = 14;

    /**
     * @param Closure(int): list<list<array{int|float,int|float,bool}>> $contoursOf outline of a codepoint
     * @return list<BlueZone>
     */
    public static function find(Closure $contoursOf, int $unitsPerEm): array
    {
        $extremes = [];
        $zones = [];
        foreach (self::ZONES as [$characters, $isTop, $isLowercaseHeight]) {
            $flats = $rounds = [];
            foreach (str_split($characters) as $character) {
                $extreme = $extremes[$character . $isTop] ??= self::extreme($contoursOf(ord($character)), $isTop, intdiv($unitsPerEm, self::FLATNESS));
                if ($extreme === null) {
                    continue;
                }
                if ($extreme[1]) {
                    $rounds[] = $extreme[0];
                } else {
                    $flats[] = $extreme[0];
                }
            }
            if ($flats !== [] || $rounds !== []) {
                $zones[] = self::createZone($flats, $rounds, $isTop, $isLowercaseHeight);
            }
        }

        return $zones;
    }

    /**
     * @param list<int> $flats
     * @param list<int> $rounds
     */
    private static function createZone(array $flats, array $rounds, bool $isTop, bool $isLowercaseHeight): BlueZone
    {
        sort($flats);
        sort($rounds);
        $flat = $flats[count($flats) >> 1] ?? $rounds[count($rounds) >> 1];
        $round = $rounds[count($rounds) >> 1] ?? $flat;
        if ($round !== $flat && $isTop !== $round > $flat) {
            $flat = $round = intdiv($flat + $round, 2);
        }

        return new BlueZone($flat, $round, $isTop, $isLowercaseHeight);
    }

    /**
     * @param list<list<array{int|float,int|float,bool}>> $contours
     * @return ?array{int,bool} height and whether it is round
     */
    private static function extreme(array $contours, bool $isTop, int $flatLength): ?array
    {
        $best = null;
        $bestContour = [];
        $bestIndex = 0;
        foreach ($contours as $contour) {
            foreach (count($contour) > 1 ? $contour : [] as $index => [, $y]) {
                $y = (int) round($y);
                if ($best === null || ($isTop ? $y > $best : $y < $best)) {
                    $best = $y;
                    $bestContour = $contour;
                    $bestIndex = $index;
                }
            }
        }

        return $best === null ? null : [$best, self::isRound($bestContour, $bestIndex, $flatLength)];
    }

    /** @param list<array{int|float,int|float,bool}> $contour */
    private static function isRound(array $contour, int $best, int $flatLength): bool
    {
        $ends = [];
        $onCurve = $contour[$best][2] ? [$contour[$best][0]] : [];
        foreach ([-1, 1] as $step) {
            $last = $best;
            for ($index = self::wrap($best + $step, $contour); $index !== $best; $index = self::wrap($index + $step, $contour)) {
                $distance = abs($contour[$index][1] - $contour[$best][1]);
                if ($distance > self::NEAR_DISTANCE && abs($contour[$index][0] - $contour[$best][0]) <= self::SLOPE * $distance) {
                    break;
                }
                $last = $index;
                if ($contour[$index][2]) {
                    $onCurve[] = $contour[$index][0];
                }
            }
            $ends[] = $contour[$last][2];
        }

        return ($onCurve === [] || max($onCurve) - min($onCurve) <= $flatLength) && in_array(false, $ends, true);
    }

    /** @param list<array{int|float,int|float,bool}> $contour */
    private static function wrap(int $index, array $contour): int
    {
        $count = count($contour);

        return ($index + $count) % $count;
    }
}
