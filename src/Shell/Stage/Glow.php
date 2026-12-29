<?php

declare(strict_types=1);

namespace Phpromium\Shell\Stage;

final class Glow
{
    private const STRENGTH = 84;
    private const SPREAD = 1500;
    private const LEVEL_STEP = 3;
    private const HIGHEST_LEVEL = 114;
    private const QUIET_LEVEL = 34;
    private const SOFT_STEPS = 16;
    private const SOFT_WIDTH = 2;
    private const SOFT_RISE = 3;

    public readonly int $reach;
    /** @var list<array{float,int}> */
    private readonly array $rings;

    /** @param array{int,int,int,int} $quiet the left, top, right and bottom cells of the area where text must stay readable */
    public function __construct(private readonly float $x, private readonly float $y, float $warmth, private readonly array $quiet)
    {
        $rings = [];
        $strength = self::STRENGTH * $warmth;
        for ($level = self::LEVEL_STEP; $level < $strength; $level += self::LEVEL_STEP) {
            $rings[] = [sqrt(self::SPREAD * log($strength / $level)), $level];
        }
        $this->rings = $rings;
        $this->reach = $rings === [] ? 0 : (int) ceil($rings[0][0]);
    }

    public function firstLine(): int
    {
        return max(0, (int) $this->y - $this->reach);
    }

    public function lastLine(int $lines): int
    {
        return min($lines - 1, (int) $this->y + $this->reach + 1);
    }

    /**
     * @param list<array{int,int}> $pieces
     * @return list<array{int,int}>
     */
    public function over(array $pieces, int $line, int $columns): array
    {
        $light = Horizon::cut($this->rings, $this->x, $line - $this->y, $columns);
        if (count($light) === 1 && $light[0][1] === 0) {
            return $pieces;
        }
        $limits = $this->limits($line);
        $merged = [];
        $ground = $shine = $first = $second = $third = 0;
        $limit = PHP_INT_MAX;
        [$firstCount, $secondCount, $thirdCount] = [count($pieces), count($light), count($limits)];
        while ($first < $firstCount || $second < $secondCount || $third < $thirdCount) {
            $nextFirst = $first < $firstCount ? $pieces[$first][0] : PHP_INT_MAX;
            $nextSecond = $second < $secondCount ? $light[$second][0] : PHP_INT_MAX;
            $nextThird = $third < $thirdCount ? $limits[$third][0] : PHP_INT_MAX;
            $column = min($nextFirst, $nextSecond, $nextThird);
            if ($nextFirst === $column) {
                $ground = $pieces[$first++][1];
            }
            if ($nextSecond === $column) {
                $shine = $light[$second++][1];
            }
            if ($nextThird === $column) {
                $limit = $limits[$third++][1];
            }
            if ($column >= $columns) {
                break;
            }
            $merged[] = [$column, max($ground, min($limit, self::HIGHEST_LEVEL, $ground + $shine))];
        }

        return $merged;
    }

    /** @return list<array{int,int}> first column and highest level of each piece around the quiet area */
    private function limits(int $line): array
    {
        [$left, $top, $right, $bottom] = $this->quiet;
        $before = $after = [];
        $previous = PHP_INT_MAX;
        for ($step = self::SOFT_STEPS; $step >= 0; $step--) {
            $margin = $step * self::SOFT_WIDTH;
            if ($line < $top - $margin || $line >= $bottom + $margin) {
                break;
            }
            $level = self::QUIET_LEVEL + $step * self::SOFT_RISE;
            $before[] = [max(0, $left - $margin), $level];
            $after[] = [$right + $margin, $previous];
            $previous = $level;
        }

        return [...$before, ...array_reverse($after)];
    }
}
