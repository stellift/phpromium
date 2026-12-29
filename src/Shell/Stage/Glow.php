<?php

declare(strict_types=1);

namespace Phpromium\Shell\Stage;

final class Glow
{
    private const STRENGTH = 84;
    private const SPREAD = 1500;
    private const LEVEL_STEP = 3;
    private const QUIET_LEVEL = 34;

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
        [$left, $top, $right, $bottom] = $this->quiet;
        $isQuiet = $line >= $top && $line < $bottom;
        $stops = $isQuiet ? [$left, $right, PHP_INT_MAX] : [PHP_INT_MAX];
        $merged = [];
        $ground = $shine = $first = $second = $stop = 0;
        $firstCount = count($pieces);
        $secondCount = count($light);
        while ($first < $firstCount || $second < $secondCount || $stops[$stop] < $columns) {
            $nextFirst = $first < $firstCount ? $pieces[$first][0] : PHP_INT_MAX;
            $nextSecond = $second < $secondCount ? $light[$second][0] : PHP_INT_MAX;
            $column = min($nextFirst, $nextSecond, $stops[$stop]);
            if ($nextFirst === $column) {
                $ground = $pieces[$first++][1];
            }
            if ($nextSecond === $column) {
                $shine = $light[$second++][1];
            }
            if ($stops[$stop] === $column) {
                $stop++;
            }
            $merged[] = [$column, $isQuiet && $stop === 1 ? max($ground, min(self::QUIET_LEVEL, $ground + $shine)) : $ground + $shine];
        }

        return $merged;
    }
}
