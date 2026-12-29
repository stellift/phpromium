<?php

declare(strict_types=1);

namespace Phpromium\Shell;

use Phpromium\Shell\Dither\Bayer;

final class LoadingBar
{
    public const HEIGHT = 6;
    private const CELL = 2;
    private const REACH_TIME = 1.6;
    private const WAITING_REACH = 0.86;
    private const TAIL = 0.42;
    private const FLOW_SPEED = 26.0;
    private const VIOLET_SPREAD = 0.3;

    public static function reach(float $elapsed): float
    {
        return self::WAITING_REACH * (1 - exp(-$elapsed / self::REACH_TIME));
    }

    /**
     * @param list<string> $ground
     * @return list<string>
     */
    public static function paint(array $ground, float $elapsed, float $finish): array
    {
        $width = intdiv(strlen($ground[0]), 4);
        $cells = intdiv($width + self::CELL - 1, self::CELL);
        $half = max(1, intdiv($cells, 2));
        $reach = self::reach($elapsed);
        $head = ($reach + (1 - $reach) * min(1.0, $finish * 2)) * $half;
        $meeting = max(0.0, $finish * 2 - 1);
        $flow = (int) ($elapsed * self::FLOW_SPEED);
        $levels = [];
        for ($distance = 0; $distance <= $half; $distance++) {
            $behind = ($head - $distance) / $half;
            $levels[] = $behind < 0 ? 0 : Bayer::level((1 - $behind / self::TAIL) * (1 - $meeting) + 0.1 * (1 - $meeting));
        }
        $violet = $meeting <= 0 ? 0.0 : self::VIOLET_SPREAD * $meeting * $half;
        foreach ($ground as $y => $row) {
            $thresholds = Bayer::thresholds()[intdiv($y, self::CELL)];
            $painted = '';
            for ($cell = 0; $cell < $cells; $cell++) {
                $isBlue = $cell < $half;
                $distance = $isBlue ? $cell : $cells - 1 - $cell;
                $phase = ($isBlue ? $cell - $flow : $cell + $flow) & Bayer::SIZE - 1;
                $fromMiddle = abs($cell - $half);
                $color = match (true) {
                    $violet > 0 && $fromMiddle < $violet && $thresholds[$phase] < Bayer::LEVELS * (1 - $fromMiddle / $violet) * (1.6 - 1.6 * $meeting) => Theme::VIOLET,
                    $thresholds[$phase] < ($levels[$distance] ?? 0) => $isBlue ? Theme::BLUE : Theme::CRIMSON,
                    default => null,
                };
                $painted .= $color === null ? substr($row, $cell * 4 * self::CELL, 4 * self::CELL) : Theme::pixels($color, self::CELL);
            }
            $ground[$y] = substr($painted, 0, $width * 4);
        }

        return $ground;
    }
}
