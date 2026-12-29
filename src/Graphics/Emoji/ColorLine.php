<?php

declare(strict_types=1);

namespace Phpromium\Graphics\Emoji;

final class ColorLine
{
    /** @param non-empty-list<array{float,array{float,float,float,float}}> $stops position and color, in order */
    public function __construct(private readonly array $stops) {}

    /** @return array{float,float,float,float} */
    public function at(float $position): array
    {
        $before = $this->stops[0];
        foreach ($this->stops as $stop) {
            if ($position < $stop[0]) {
                $share = $stop[0] === $before[0] ? 1.0 : max(0.0, ($position - $before[0]) / ($stop[0] - $before[0]));

                return array_map(static fn(float $from, float $to) => $from + ($to - $from) * $share, $before[1], $stop[1]);
            }
            $before = $stop;
        }

        return $before[1];
    }
}
