<?php

declare(strict_types=1);

namespace Phpromium\Layout\Grid;

use Phpromium\Layout\Alignment;
use Phpromium\Layout\Box;
use Phpromium\Layout\Constraints;
use Phpromium\Layout\ContainingBlock;
use Phpromium\Layout\Formatter;
use Phpromium\Layout\Fragment\BoxFragment;
use Phpromium\Layout\Fragment\OutOfFlowFragment;

final class GridFormatter extends Formatter
{
    private ExplicitGrid $grid;
    private TrackPositions $columns;
    private TrackPositions $rows;

    public function format(): float
    {
        $this->sizeColumns();
        $style = $this->box->style;
        $height = $this->sizeRows($this->space->subgrid?->rows === null ? $style['align-content'] ?? 'normal' : 'start');
        foreach ($this->grid->items as $item) {
            $this->placeItem($item);
        }
        $this->fragment->gridAreas = new GridAreaLocator($this->grid->lines, $this->rows, $this->columns, $this->fragment->edges, $this->space->width, $height);
        foreach ($this->context->tree->children($this->box) as $child) {
            if ($child->isAbsolute) {
                $this->placeOutOfFlow($child, $height);
            }
        }

        return $height;
    }

    private function sizeColumns(): void
    {
        $width = $this->space->width;
        $children = $this->context->tree->children($this->box);
        $this->grid = new ExplicitGrid($this->box, $children, $width, $this->space->height, $this->space->subgrid, $this->space->minHeight, $this->space->maxHeight);
        $justification = $this->space->subgrid?->columns === null ? $this->box->style['justify-content'] ?? 'normal' : 'start';
        $contributions = ColumnContributions::measure($this->grid, $this->context->intrinsic, $this->context->tree);
        TrackSizer::resolve($this->grid->columns, $contributions, $this->grid->columnGap, $width, false, Alignment::stretches($justification));
        $this->columns = new TrackPositions($this->grid->columns, $this->grid->columnGap, $width, $justification);
    }

    /** @return list<TrackContribution> */
    public function measureRows(): array
    {
        $this->sizeColumns();

        return $this->rowContributions();
    }

    /** @return list<TrackContribution> */
    private function rowContributions(): array
    {
        $contributions = [];
        foreach ($this->grid->items as $item) {
            if (InheritedTracks::isRequestedBy($item->box, 'rows')) {
                array_push($contributions, ...$this->subgridRowContributions($item));
                continue;
            }
            $area = $this->columns->size($item->column, $item->columnSpan);
            $margins = $item->box->margin('top', $area) + $item->box->margin('bottom', $area);
            $height = $this->layoutItem($item, null)->height + $margins;
            $contributions[] = TrackContribution::ofItem($item->box, $item->row, $item->rowSpan, 'height', $height, $height, $margins, $item->box->edges($area)->vertical);
        }

        return $contributions;
    }

    /** @return list<TrackContribution> */
    private function subgridRowContributions(GridItem $item): array
    {
        $box = $item->box;
        $area = $this->columns->size($item->column, $item->columnSpan);
        $gap = $this->contributedRowGap($box) ?? $this->grid->rowGap;
        $rows = InheritedTracks::unsized($item->row, $item->rowSpan, $gap, $this->grid->rowLines);
        $width = $area - $box->margin('left', $area) - $box->margin('right', $area);
        $constraints = new Constraints($area, null, $width, subgrid: new Subgrid($rows, $this->inheritedColumns($item)));
        $edges = $box->edges($area);

        return TrackContribution::fromSubgrid(
            $this->boxes->measureSubgridRows($box, $constraints),
            $item->row,
            $item->rowSpan,
            $box->margin('top', $area) + $edges->top,
            $box->margin('bottom', $area) + $edges->bottom,
            $gap - $this->grid->rowGap,
        );
    }

    private function contributedRowGap(Box $box): ?float
    {
        $edges = $box->edges($this->space->width)->vertical;
        $specified = $box->borderBoxLength('height', $this->space->height, $edges);

        return $box->length('row-gap', max(0.0, ($specified ?? $edges) - $edges));
    }

    private function inheritedColumns(GridItem $item): ?InheritedTracks
    {
        $box = $item->box;
        if (!InheritedTracks::isRequestedBy($box, 'columns')) {
            return null;
        }
        $area = $this->columns->size($item->column, $item->columnSpan);
        $edges = $box->edges($area);

        return InheritedTracks::of(
            $this->columns,
            $item->column,
            $item->columnSpan,
            $box->length('column-gap', $area),
            $box->margin('left', $area) + $edges->left,
            $box->margin('right', $area) + $edges->right,
            $this->grid->columnLines,
        );
    }

    private function inheritedRows(GridItem $item, float $areaWidth): ?InheritedTracks
    {
        $box = $item->box;
        if (!InheritedTracks::isRequestedBy($box, 'rows')) {
            return null;
        }
        $edges = $box->edges($areaWidth);

        return InheritedTracks::of(
            $this->rows,
            $item->row,
            $item->rowSpan,
            $box->length('row-gap', max(0.0, $this->rows->size($item->row, $item->rowSpan) - $edges->vertical)),
            $box->margin('top', $areaWidth) + $edges->top,
            $box->margin('bottom', $areaWidth) + $edges->bottom,
            $this->grid->rowLines,
        );
    }

    private function sizeRows(string $alignment): float
    {
        $contributions = $this->rowContributions();
        $available = $this->space->height;
        $stretches = Alignment::stretches($alignment);
        TrackSizer::resolve($this->grid->rows, $contributions, $this->grid->rowGap, $available, false, $stretches);
        $this->rows = new TrackPositions($this->grid->rows, $this->grid->rowGap, $available, $alignment);
        $total = max($this->space->minHeight, min($this->space->maxHeight, $this->rows->total));
        if ($available === null && ($total !== $this->rows->total || $this->grid->hasRelativeRows())) {
            $available = $total;
            if ($total > $this->rows->total || $this->grid->hasRelativeRows() || $this->grid->hasFlexibleRows()) {
                $this->grid->resolveRows($available);
                TrackSizer::resolve($this->grid->rows, $contributions, $this->grid->rowGap, $available, false, $stretches);
            }
            $this->rows = new TrackPositions($this->grid->rows, $this->grid->rowGap, $available, $alignment);
        }

        return $available === null ? $this->rows->total : max($available, 0.0);
    }

    private function placeOutOfFlow(Box $box, float $height): void
    {
        $isContaining = $this->box->isPositioned() || $this->box->containsFixed();
        $area = $isContaining ? $this->fragment->gridAreas->locate($box) : new ContainingBlock($this->x, $this->top, $this->space->width, $height);
        $placeholder = new OutOfFlowFragment(
            $box,
            $area->width,
            $area->height,
            Alignment::fraction($this->justification($box)),
            Alignment::fraction($this->alignment($box)),
        );
        $this->fragment->add($placeholder->moveTo($area->x, $area->y));
    }

    private function justification(Box $box): string
    {
        $own = $box->style['justify-self'] ?? 'auto';

        return $own === 'auto' ? $this->box->style['justify-items'] ?? 'normal' : $own;
    }

    private function alignment(Box $box): string
    {
        $own = $box->style['align-self'] ?? 'auto';

        return $own === 'auto' ? $this->box->style['align-items'] ?? 'normal' : $own;
    }

    private function layoutItem(GridItem $item, ?float $areaHeight): BoxFragment
    {
        $box = $item->box;
        $areaWidth = $this->columns->size($item->column, $item->columnSpan);
        $sizer = $this->context->sizer;
        $edges = $box->edges($areaWidth);
        $width = $height = null;
        $columns = $this->inheritedColumns($item);
        $rows = $areaHeight === null ? null : $this->inheritedRows($item, $areaWidth);
        if ($columns !== null) {
            $width = $areaWidth - $box->margin('left', $areaWidth) - $box->margin('right', $areaWidth);
        } elseif ($this->stretches($box, $this->justification($box), 'width', 'left', 'right')) {
            $width = $sizer->limitWidth($box, $areaWidth - $box->margin('left', $areaWidth) - $box->margin('right', $areaWidth), $areaWidth, $edges);
        }
        if ($rows !== null) {
            $height = $areaHeight - $box->margin('top', $areaWidth) - $box->margin('bottom', $areaWidth);
        } elseif ($areaHeight !== null && $this->stretches($box, $this->alignment($box), 'height', 'top', 'bottom')) {
            [$minimum, $maximum] = $sizer->heightLimits($box, $areaHeight, $edges);
            $height = max($minimum, min($maximum, $areaHeight - $box->margin('top', $areaWidth) - $box->margin('bottom', $areaWidth)));
        }

        return $this->boxes->layout($box, new Constraints($areaWidth, $areaHeight, $width, $height, $width === null, subgrid: $columns === null && $rows === null ? null : new Subgrid($rows, $columns)));
    }

    private function stretches(Box $box, string $alignment, string $dimension, string $start, string $end): bool
    {
        return Alignment::stretches($alignment) && !$box->isReplaced && ($box->style[$dimension] ?? 'auto') === 'auto'
            && !$box->hasAutoMargin($start) && !$box->hasAutoMargin($end)
            && ($dimension === 'width' || !isset($box->style['aspect-ratio']));
    }

    private function placeItem(GridItem $item): void
    {
        $box = $item->box;
        $areaWidth = $this->columns->size($item->column, $item->columnSpan);
        $areaHeight = $this->rows->size($item->row, $item->rowSpan);
        $fragment = $this->layoutItem($item, $areaHeight);
        $x = $this->x + $this->columns->start($item->column)
            + self::offset($box, $areaWidth, $areaWidth - $fragment->width, 'left', 'right', $this->justification($box));
        $y = $this->top + $this->rows->start($item->row)
            + self::offset($box, $areaWidth, $areaHeight - $fragment->height, 'top', 'bottom', $this->alignment($box));
        $this->fragment->add($fragment->moveTo($x, $y));
        $baseline = $y + ($fragment->firstBaseline ?? $fragment->height);
        $this->fragment->noteBaselines($baseline, $baseline);
    }

    private static function offset(Box $box, float $areaWidth, float $free, string $start, string $end, string $alignment): float
    {
        $margin = $box->margin($start, $areaWidth);
        $free -= $margin + $box->margin($end, $areaWidth);
        if ($box->hasAutoMargin($start)) {
            return max(0.0, $free) / ($box->hasAutoMargin($end) ? 2 : 1);
        }

        return $box->hasAutoMargin($end) ? $margin : $margin + $free * Alignment::fraction($alignment);
    }
}
