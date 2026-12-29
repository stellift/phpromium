<?php

declare(strict_types=1);

namespace Phpromium\Layout\Grid;

use Phpromium\Layout\BoxTree;
use Phpromium\Layout\IntrinsicSizer;

final class ColumnContributions
{
    /** @return list<TrackContribution> */
    public static function measure(ExplicitGrid $grid, IntrinsicSizer $intrinsic, BoxTree $tree): array
    {
        $contributions = [];
        foreach ($grid->items as $item) {
            if (InheritedTracks::isRequestedBy($item->box, 'columns')) {
                array_push($contributions, ...self::measureSubgrid($grid, $item, $intrinsic, $tree));
            } else {
                $contributions[] = self::measureItem($item, $intrinsic);
            }
        }

        return $contributions;
    }

    /** @return list<TrackContribution> */
    private static function measureSubgrid(ExplicitGrid $grid, GridItem $item, IntrinsicSizer $intrinsic, BoxTree $tree): array
    {
        $box = $item->box;
        $gap = $box->length('column-gap', 0.0) ?? $grid->columnGap;
        $columns = InheritedTracks::unsized($item->column, $item->columnSpan, $gap, $grid->columnLines);
        $rows = InheritedTracks::isRequestedBy($box, 'rows')
            ? InheritedTracks::unsized($item->row, $item->rowSpan, 0.0, $grid->rowLines)
            : null;
        $subgrid = new ExplicitGrid($box, $tree->children($box), null, null, new Subgrid($rows, $columns));
        $edges = $box->edges(0);

        return TrackContribution::fromSubgrid(
            self::measure($subgrid, $intrinsic, $tree),
            $item->column,
            $item->columnSpan,
            $box->margin('left', 0) + $edges->left,
            $box->margin('right', 0) + $edges->right,
            $gap - $grid->columnGap,
        );
    }

    private static function measureItem(GridItem $item, IntrinsicSizer $intrinsic): TrackContribution
    {
        $box = $item->box;
        [$minimum, $maximum] = $intrinsic->outerSizes($box);

        $margins = $box->margin('left', 0) + $box->margin('right', 0);

        return TrackContribution::ofItem($box, $item->column, $item->columnSpan, 'width', $minimum, $maximum, $margins, $box->edges(0)->horizontal);
    }
}
