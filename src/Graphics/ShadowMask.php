<?php

declare(strict_types=1);

namespace Phpromium\Graphics;

final class ShadowMask
{
    private const REACH = 3;
    private const MAX_CACHED_TILES = 200;
    private const FULL_WEIGHT = 256;

    /** @var array<string,list<list<int>>> */
    private static array $tiles = [];
    /** @var list<list<int>> */
    private readonly array $tile;
    private readonly int $margin;
    private readonly int $left;
    private readonly int $top;
    private readonly int $width;
    private readonly int $height;

    public function __construct(RoundedRectangle $shape, float $deviation)
    {
        $this->margin = (int) ceil($deviation * self::REACH);
        $this->left = (int) round($shape->left) - $this->margin;
        $this->top = (int) round($shape->top) - $this->margin;
        $width = max(0, (int) round($shape->width()));
        $height = max(0, (int) round($shape->height()));
        $this->width = $width + 2 * $this->margin;
        $this->height = $height + 2 * $this->margin;
        $radius = min(max(array_merge(...$shape->radii)), $width / 2, $height / 2);
        $significant = 2 * ((int) ceil($radius) + $this->margin) + 2;
        $width = min($width, $significant + $width % 2);
        $height = min($height, $significant + $height % 2);
        $key = "$width:$height:$radius:$deviation";
        if (!isset(self::$tiles[$key]) && count(self::$tiles) >= self::MAX_CACHED_TILES) {
            self::$tiles = [];
        }
        $this->tile = self::$tiles[$key] ??= $this->createTile($width, $height, $radius, max(0.1, $deviation));
    }

    public function bounds(): PixelBounds
    {
        return new PixelBounds($this->left, $this->top, $this->left + $this->width, $this->top + $this->height);
    }

    /** @return list<list<int>> */
    private function createTile(int $width, int $height, float $radius, float $deviation): array
    {
        if ($width === 0 || $height === 0) {
            return [[0]];
        }
        $columns = intdiv($width + 1, 2) + $this->margin;
        $rows = intdiv($height + 1, 2) + $this->margin;
        $curvedRows = (int) ceil($radius);
        $profiles = [];
        for ($row = 0; $row < $curvedRows; $row++) {
            $rise = max(0.0, $radius - $row - 0.5);
            $inset = $radius - sqrt(max(0.0, $radius * $radius - $rise * $rise));
            $profiles[] = $this->horizontalProfile($columns, $inset, $width - $inset, $deviation);
        }
        $straight = $this->horizontalProfile($columns, 0, $width, $deviation);
        $tile = [];
        for ($row = 0; $row < $rows; $row++) {
            $center = $row - $this->margin + 0.5;
            $straightShare = self::share($center, $curvedRows, $height - $curvedRows, $deviation);
            $sums = array_map(static fn(float $value) => $value * $straightShare, $straight);
            foreach ($profiles as $index => $profile) {
                $share = self::share($center, $index, $index + 1, $deviation) + self::share($center, $height - $index - 1, $height - $index, $deviation);
                if ($share > 0.0005) {
                    foreach ($profile as $column => $value) {
                        $sums[$column] += $value * $share;
                    }
                }
            }
            $tile[] = array_map(static fn(float $sum) => (int) (min(1.0, $sum) * self::FULL_WEIGHT + 0.5), $sums);
        }

        return $tile;
    }

    /** @return list<float> */
    private function horizontalProfile(int $columns, float $start, float $end, float $deviation): array
    {
        $profile = [];
        for ($column = 0; $column < $columns; $column++) {
            $profile[] = self::share($column - $this->margin + 0.5, $start, $end, $deviation);
        }

        return $profile;
    }

    private static function share(float $center, float $start, float $end, float $deviation): float
    {
        return $end <= $start ? 0.0 : self::cumulative(($end - $center) / $deviation) - self::cumulative(($start - $center) / $deviation);
    }

    private static function cumulative(float $value): float
    {
        $t = 1 / (1 + 0.2316419 * abs($value));
        $tail = 0.3989422804 * exp(-$value * $value / 2) * $t * (0.319381530 + $t * (-0.356563782 + $t * (1.781477937 + $t * (-1.821255978 + $t * 1.330274429))));

        return $value >= 0 ? 1 - $tail : $tail;
    }

    public function tileRow(int $y): int
    {
        $row = $y - $this->top;

        return $row < 0 || $row >= $this->height ? -1 : min($row, $this->height - 1 - $row, count($this->tile) - 1);
    }

    /** @return list<array{int,int,int|list<int>}> */
    public function segments(int $tileRow, int $left, int $right, bool $isInverted): array
    {
        $weights = $tileRow < 0 ? [0] : $this->tile[$tileRow];
        if ($isInverted) {
            $weights = array_map(static fn(int $weight) => self::FULL_WEIGHT - $weight, $weights);
        }
        $size = min(count($weights), intdiv($this->width + 1, 2));
        $weights = array_slice($weights, 0, $size);
        $end = $this->left + $this->width;
        $outside = $isInverted ? self::FULL_WEIGHT : 0;
        $segments = [
            [$left, $this->left, $outside],
            [$this->left, $this->left + $size, $weights],
            [$this->left + $size, $end - $size, $weights[$size - 1] ?? $outside],
            [max($end - $size, $this->left + $size), $end, array_reverse(array_slice($weights, 0, min($size, $this->width - $size)))],
            [$end, $right, $outside],
        ];

        return self::crop($segments, $left, $right);
    }

    /**
     * @param list<array{int,int,int|list<int>}> $segments
     * @return list<array{int,int,int|list<int>}>
     */
    private static function crop(array $segments, int $left, int $right): array
    {
        $cropped = [];
        foreach ($segments as [$start, $end, $weights]) {
            $visibleStart = max($start, $left);
            $visibleEnd = min($end, $right);
            if ($visibleEnd > $visibleStart && $weights !== 0) {
                $cropped[] = [$visibleStart, $visibleEnd, is_int($weights) ? $weights : array_slice($weights, $visibleStart - $start, $visibleEnd - $visibleStart)];
            }
        }

        return $cropped;
    }
}
