<?php

declare(strict_types=1);

namespace Phpromium\Svg;

final class GradientPaint implements Paint
{
    private const RAMP_SIZE = 256;

    /** @var list<array{int,int,int,float}> */
    private readonly array $ramp;

    /** @param non-empty-list<array{float,array{int,int,int,float}}> $stops */
    public function __construct(
        array $stops,
        private readonly Matrix $toGradient,
        private readonly bool $isRadial,
        private readonly float $focalX,
        private readonly float $focalY,
        private readonly string $spread,
    ) {
        $this->ramp = self::buildRamp($stops);
    }

    /**
     * @param non-empty-list<array{float,array{int,int,int,float}}> $stops
     * @return list<array{int,int,int,float}>
     */
    private static function buildRamp(array $stops): array
    {
        $ramp = [];
        $next = 0;
        for ($index = 0; $index < self::RAMP_SIZE; $index++) {
            $offset = $index / (self::RAMP_SIZE - 1);
            while ($next < count($stops) && $stops[$next][0] <= $offset) {
                $next++;
            }
            $before = $stops[max(0, $next - 1)];
            $after = $stops[min(count($stops) - 1, $next)];
            $distance = $after[0] - $before[0];
            $share = $distance > 0 ? max(0, min(1, ($offset - $before[0]) / $distance)) : 0;
            $ramp[] = [
                (int) round($before[1][0] + ($after[1][0] - $before[1][0]) * $share),
                (int) round($before[1][1] + ($after[1][1] - $before[1][1]) * $share),
                (int) round($before[1][2] + ($after[1][2] - $before[1][2]) * $share),
                $before[1][3] + ($after[1][3] - $before[1][3]) * $share,
            ];
        }

        return $ramp;
    }

    public function uniformColor(): ?array
    {
        return null;
    }

    public function colorAt(float $x, float $y): array
    {
        [$x, $y] = $this->toGradient->apply($x, $y);
        $position = $this->isRadial ? $this->radialPosition($x, $y) : $x;
        $position = match ($this->spread) {
            'repeat' => $position - floor($position),
            'reflect' => 1 - abs(fmod(abs($position), 2) - 1),
            default => max(0, min(1, $position)),
        };

        return $this->ramp[(int) round($position * (self::RAMP_SIZE - 1))];
    }

    private function radialPosition(float $x, float $y): float
    {
        $dx = $x - $this->focalX;
        $dy = $y - $this->focalY;
        $squared = $dx * $dx + $dy * $dy;
        if ($squared === 0.0) {
            return 0.0;
        }
        $projection = $this->focalX * $dx + $this->focalY * $dy;
        $remaining = 1 - $this->focalX ** 2 - $this->focalY ** 2;

        return $squared / (sqrt($projection * $projection + $squared * $remaining) - $projection);
    }
}
