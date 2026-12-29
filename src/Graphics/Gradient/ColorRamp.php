<?php

declare(strict_types=1);

namespace Phpromium\Graphics\Gradient;

final class ColorRamp
{
    private const RESOLUTION = 1024;

    public readonly bool $isOpaque;
    /** @var list<int> */
    private array $pixels = [];
    private float $origin = 0.0;
    private float $period = 1.0;

    /** @param non-empty-list<ColorStop> $stops */
    public function __construct(array $stops, private readonly bool $isRepeating)
    {
        $this->isOpaque = array_all($stops, static fn(ColorStop $stop) => $stop->color[3] >= 1);
        $last = $stops[count($stops) - 1];
        if ($isRepeating) {
            $this->origin = $stops[0]->position;
            $this->period = max(1e-6, $last->position - $this->origin);
        }
        $index = 0;
        for ($step = 0; $step <= self::RESOLUTION; $step++) {
            $position = $this->origin + $step / self::RESOLUTION * $this->period;
            while ($index < count($stops) && $stops[$index]->position <= $position) {
                $index++;
            }
            $this->pixels[] = match (true) {
                $index === 0 => self::pack($stops[0]->color),
                $index === count($stops) => self::pack($last->color),
                default => self::interpolate($stops[$index - 1], $stops[$index], $position),
            };
        }
    }

    private static function interpolate(ColorStop $from, ColorStop $to, float $position): int
    {
        $share = ($position - $from->position) / ($to->position - $from->position);
        $alpha = $from->color[3] + ($to->color[3] - $from->color[3]) * $share;
        if ($alpha <= 0) {
            return 0;
        }
        $channels = [];
        for ($channel = 0; $channel < 3; $channel++) {
            $start = $from->color[$channel] * $from->color[3];
            $channels[] = ($start + ($to->color[$channel] * $to->color[3] - $start) * $share) / $alpha;
        }

        return self::pack([...$channels, $alpha]);
    }

    /** @param array{int|float,int|float,int|float,float} $color */
    private static function pack(array $color): int
    {
        [$red, $green, $blue, $alpha] = $color;

        return (int) round($alpha * 255) << 24 | (int) round($red * $alpha) << 16 | (int) round($green * $alpha) << 8 | (int) round($blue * $alpha);
    }

    public function at(float $position): int
    {
        if ($this->isRepeating) {
            $position = ($position - $this->origin) / $this->period;
            $position -= floor($position);
        }

        return $this->pixels[(int) (max(0.0, min(1.0, $position)) * self::RESOLUTION + 0.5)];
    }
}
