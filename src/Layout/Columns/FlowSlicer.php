<?php

declare(strict_types=1);

namespace Phpromium\Layout\Columns;

use Phpromium\Layout\BoxEdges;
use Phpromium\Layout\Fragment\BoxFragment;
use Phpromium\Layout\Fragment\Fragment;

final class FlowSlicer
{
    private const TOLERANCE = 0.01;

    /** @param list<array{float,float}> $columns where each column starts and ends in the flow */
    public function __construct(private readonly array $columns, private readonly float $height, private readonly FlowPieces $pieces) {}

    /** @return array<int,list<Fragment>> children by column, relative to the top of the column */
    public function slice(BoxFragment $flow): array
    {
        $slices = [];
        foreach ($flow->children as $child) {
            foreach ($this->cut($child, $child->y) as $column => [$piece, $top]) {
                $slices[$column][] = $piece->moveTo($child->x, $top - $this->columns[$column][0]);
            }
        }

        return $slices;
    }

    /** @return array<int,array{Fragment,float}> pieces with their position in the flow */
    private function cut(Fragment $fragment, float $top): array
    {
        $first = $this->columnAt($top);
        if (!$fragment instanceof BoxFragment || $fragment->box->isInlineLevel || $this->pieces->isMonolithic($fragment)) {
            return [$first => [$fragment, $top]];
        }
        $bottom = $top + $fragment->height;
        $last = max($first, $this->columnAt($bottom - 2 * self::TOLERANCE));
        if ($first === $last) {
            return [$first => [$fragment, $top]];
        }
        $pieces = [];
        for ($column = $first; $column <= $last; $column++) {
            $start = $column === $first ? $top : $this->columns[$column][0];
            $end = $column === $last ? $bottom : max($start, $this->columns[$column][0] + $this->height);
            $pieces[$column] = [self::piece($fragment, $end - $start, $column === $first, $column === $last), $start];
        }
        foreach ($fragment->children as $child) {
            foreach ($this->cut($child, $top + $child->y) as $column => [$piece, $childTop]) {
                $column = max($first, min($last, $column));
                $pieces[$column][0]->add($piece->moveTo($child->x, $childTop - $pieces[$column][1]));
            }
        }

        return $pieces;
    }

    private function columnAt(float $y): int
    {
        for ($column = count($this->columns) - 1; $column > 0; $column--) {
            if ($y >= $this->columns[$column][0] - self::TOLERANCE) {
                return $column;
            }
        }

        return 0;
    }

    private static function piece(BoxFragment $fragment, float $height, bool $isFirst, bool $isLast): BoxFragment
    {
        $edges = $fragment->edges;
        $piece = new BoxFragment($fragment->box, $fragment->width, $height, new BoxEdges(
            $isFirst ? $edges->borderTop : 0.0,
            $edges->borderRight,
            $isLast ? $edges->borderBottom : 0.0,
            $edges->borderLeft,
            $isFirst ? $edges->paddingTop : 0.0,
            $edges->paddingRight,
            $isLast ? $edges->paddingBottom : 0.0,
            $edges->paddingLeft,
        ));
        $piece->naturalHeight = $height;
        $piece->isContinuation = !$isFirst;

        return $piece;
    }
}
