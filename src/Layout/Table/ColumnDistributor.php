<?php

declare(strict_types=1);

namespace Phpromium\Layout\Table;

final class ColumnDistributor
{
    /**
     * @param list<TableColumn> $columns
     * @return list<float>
     */
    public static function distribute(array $columns, float $available): array
    {
        $guess = array_column($columns, 'minimum');
        $remaining = $available - array_sum($guess);
        if ($remaining <= 0) {
            return $guess;
        }
        foreach (self::steps($columns, $available) as $targets) {
            $growth = 0.0;
            foreach ($targets as $index => $target) {
                $growth += $target - $guess[$index];
            }
            $share = $growth <= $remaining ? 1.0 : $remaining / $growth;
            foreach ($targets as $index => $target) {
                $guess[$index] += ($target - $guess[$index]) * $share;
            }
            if ($share < 1.0) {
                return $guess;
            }
            $remaining -= $growth;
        }

        return $remaining > 0 ? self::expand($columns, $guess, $remaining) : $guess;
    }

    /**
     * @param list<TableColumn> $columns
     * @return list<float>
     */
    public static function distributeFixed(array $columns, float $available): array
    {
        $widths = $elastic = [];
        foreach ($columns as $index => $column) {
            $widths[] = $column->percentage === null ? ($column->isFixed ? $column->maximum : 0.0) : $column->percentage / 100 * $available;
            if ($column->isElastic()) {
                $elastic[] = $index;
            }
        }
        $remaining = $available - array_sum($widths);
        if ($remaining <= 0) {
            return $widths;
        }
        foreach ($elastic as $index) {
            $widths[$index] = $remaining / count($elastic);
        }

        return $elastic === [] ? self::expand($columns, $widths, $remaining) : $widths;
    }

    /**
     * @param list<TableColumn> $columns
     * @return list<array<int,float>>
     */
    private static function steps(array $columns, float $available): array
    {
        $relative = $fixed = $elastic = [];
        foreach ($columns as $index => $column) {
            if ($column->percentage !== null) {
                $relative[$index] = max($column->minimum, $column->percentage / 100 * $available);
            } elseif ($column->isFixed) {
                $fixed[$index] = $column->maximum;
            } else {
                $elastic[$index] = $column->maximum;
            }
        }

        return [$relative, $fixed, $elastic];
    }

    /**
     * @param list<TableColumn> $columns
     * @param list<float> $widths
     * @return list<float>
     */
    private static function expand(array $columns, array $widths, float $remaining): array
    {
        $elastic = $fixed = $relative = [];
        foreach ($columns as $index => $column) {
            if ($column->percentage !== null) {
                $relative[$index] = $column->percentage;
            } elseif ($column->isFixed) {
                $fixed[$index] = $column->maximum;
            } else {
                $elastic[$index] = $column->maximum;
            }
        }
        $weights = array_find([$elastic, $fixed, $relative], static fn(array $group) => array_sum($group) > 0) ?? array_fill(0, count($columns), 1.0);
        $total = array_sum($weights);
        foreach ($total > 0 ? $weights : [] as $index => $weight) {
            $widths[$index] += $remaining * $weight / $total;
        }

        return $widths;
    }
}
