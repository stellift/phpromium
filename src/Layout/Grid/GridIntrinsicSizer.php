<?php

declare(strict_types=1);

namespace Phpromium\Layout\Grid;

use Phpromium\Layout\Box;
use Phpromium\Layout\BoxTree;
use Phpromium\Layout\IntrinsicSizer;

final class GridIntrinsicSizer
{
    /**
     * @param list<Box> $children
     * @return array{float,float}
     */
    public static function measure(Box $container, array $children, IntrinsicSizer $intrinsic, BoxTree $tree): array
    {
        $grid = new ExplicitGrid($container, $children, null, null);
        $contributions = ColumnContributions::measure($grid, $intrinsic, $tree);
        $gaps = $grid->columnGap * max(0, count(array_filter($grid->columns, static fn(GridTrack $track) => !$track->isCollapsed)) - 1);
        TrackSizer::resolve($grid->columns, $contributions, $grid->columnGap, null, true, false);
        $minimum = array_sum(array_column($grid->columns, 'base'));
        TrackSizer::resolve($grid->columns, $contributions, $grid->columnGap, null, false, false);

        return [$minimum + $gaps, array_sum(array_column($grid->columns, 'base')) + $gaps];
    }
}
