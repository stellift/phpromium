<?php

declare(strict_types=1);

namespace Phpromium\Paint\Style;

use Phpromium\Css\Length;
use Phpromium\Css\Splitter;
use Phpromium\Graphics\Gradient\ColorRamp;
use Phpromium\Graphics\Gradient\ColorStop;

final class GradientStops
{
    /** @param list<array{?array{int,int,int,float},?string}> $stops */
    private function __construct(private readonly array $stops, private readonly bool $isRepeating) {}

    /** @param list<string> $sources */
    public static function parse(array $sources, bool $isRepeating, string $currentColor): ?self
    {
        $stops = [];
        foreach ($sources as $source) {
            $color = null;
            $positions = [];
            foreach (Splitter::split($source, ' ') as $part) {
                $parsed = StyleColor::parse($part, $currentColor);
                if ($parsed === null) {
                    $positions[] = $part;
                } else {
                    $color = $parsed;
                }
            }
            foreach ($positions === [] ? [null] : $positions as $position) {
                $stops[] = [$color, $position];
            }
        }
        $colored = array_filter($stops, static fn(array $stop) => $stop[0] !== null);

        return $colored === [] || $stops[0][0] === null || $stops[count($stops) - 1][0] === null ? null : new self($stops, $isRepeating);
    }

    public function ramp(float $length, float $fontSize): ColorRamp
    {
        $positions = $this->resolvePositions(max(1e-6, $length), $fontSize);
        $stops = [];
        foreach ($this->stops as $index => [$color]) {
            $stops[] = new ColorStop($positions[$index], $color ?? self::middleColor($this->stops[$index - 1][0], $this->stops[$index + 1][0]));
        }

        return new ColorRamp($stops, $this->isRepeating);
    }

    /**
     * @param ?array{int,int,int,float} $before
     * @param ?array{int,int,int,float} $after
     * @return array{int,int,int,float}
     */
    private static function middleColor(?array $before, ?array $after): array
    {
        $before ??= $after ?? [0, 0, 0, 0.0];
        $after ??= $before;

        return [
            $before[0] + $after[0] >> 1,
            $before[1] + $after[1] >> 1,
            $before[2] + $after[2] >> 1,
            ($before[3] + $after[3]) / 2,
        ];
    }

    /** @return list<float> */
    private function resolvePositions(float $length, float $fontSize): array
    {
        $last = count($this->stops) - 1;
        $positions = [];
        $highest = -INF;
        foreach ($this->stops as $index => [, $position]) {
            $resolved = $position === null ? null : self::resolvePosition($position, $length, $fontSize);
            $resolved ??= match ($index) {
                0 => 0.0,
                $last => 1.0,
                default => null,
            };
            if ($resolved !== null) {
                $highest = $resolved = max($highest, $resolved);
            }
            $positions[] = $resolved;
        }

        return self::spreadMissing($positions);
    }

    private static function resolvePosition(string $position, float $length, float $fontSize): ?float
    {
        $angle = Angle::parse($position);
        if ($angle !== null) {
            return $angle / (2 * M_PI);
        }
        $resolved = Length::resolve($position, $fontSize, $length);

        return $resolved === null ? null : $resolved / $length;
    }

    /**
     * @param list<?float> $positions
     * @return list<float>
     */
    private static function spreadMissing(array $positions): array
    {
        $previous = 0;
        foreach ($positions as $index => $position) {
            if ($position === null) {
                continue;
            }
            for ($missing = $previous + 1; $missing < $index; $missing++) {
                $positions[$missing] = $positions[$previous] + ($position - $positions[$previous]) * ($missing - $previous) / ($index - $previous);
            }
            $previous = $index;
        }

        return $positions;
    }
}
