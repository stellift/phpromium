<?php

declare(strict_types=1);

namespace Phpromium\Layout\Columns;

use Phpromium\Layout\Fragment\BoxFragment;

final class FlowPieces
{
    private const FORCED = ['column' => true, 'always' => true, 'all' => true];
    private const AVOIDED = ['avoid' => true, 'avoid-column' => true];
    private const DEFAULT_LINES = 2;
    private const FLOWS = ['block' => true, 'list-item' => true, 'flow-root' => true, 'flex' => true, 'grid' => true];
    private const PARALLEL = ['flex' => true, 'grid' => true];
    private const TOLERANCE = 0.01;

    public function __construct(private readonly float $limit) {}

    /** @return list<FlowPiece> */
    public function of(BoxFragment $flow): array
    {
        return self::join($this->collect($flow, 0.0));
    }

    public function isMonolithic(BoxFragment $fragment): bool
    {
        $box = $fragment->box;

        return !isset(self::FLOWS[$box->display]) || $box->isReplaced || $box->isScrollContainer() || $box->hasContainedHeight()
            || ($fragment->height <= $this->limit && isset(self::AVOIDED[$box->style['break-inside'] ?? ''])) || ColumnGrid::isRequestedBy($box);
    }

    /** @return list<FlowPiece> */
    private function collect(BoxFragment $fragment, float $top): array
    {
        if ($fragment->lines !== []) {
            return self::lines($fragment, $top);
        }
        $pieces = [];
        $isAttached = $isForced = false;
        foreach ($fragment->children as $child) {
            if (!$child instanceof BoxFragment || $child->box->isInlineLevel) {
                continue;
            }
            $style = $child->box->style;
            $inner = $this->piecesOf($child, $top + $child->y);
            if ($inner === []) {
                continue;
            }
            $inner[0]->isForced = $inner[0]->isForced || $isForced || isset(self::FORCED[$style['break-before'] ?? '']);
            if ($inner[0]->isForced) {
                $inner[0]->margin = max($inner[0]->margin, $child->box->marginBefore?->value() ?? 0.0);
            }
            $inner[0]->isAttached = $isAttached || isset(self::AVOIDED[$style['break-before'] ?? '']);
            $isForced = isset(self::FORCED[$style['break-after'] ?? '']);
            $isAttached = isset(self::AVOIDED[$style['break-after'] ?? '']);
            array_push($pieces, ...$inner);
        }

        return $pieces;
    }

    /** @return list<FlowPiece> */
    private function piecesOf(BoxFragment $fragment, float $top): array
    {
        $bottom = $top + $fragment->height;
        if ($this->isMonolithic($fragment)) {
            return [new FlowPiece($top, $bottom)];
        }
        $pieces = $this->collect($fragment, $top);
        if (isset(self::PARALLEL[$fragment->box->display])) {
            $pieces = self::merge($pieces);
        }
        $edges = $fragment->edges;
        if ($pieces !== []) {
            $pieces[0]->start = min($pieces[0]->start, $top);
        } elseif ($edges->top > 0) {
            $pieces[] = new FlowPiece($top, $top + $edges->top);
        } elseif ($fragment->height <= 0) {
            return [];
        }

        return self::close($pieces, $top, $bottom - $edges->bottom, $bottom);
    }

    /**
     * @param list<FlowPiece> $pieces
     * @return list<FlowPiece>
     */
    private static function close(array $pieces, float $top, float $contentBottom, float $bottom): array
    {
        $end = $pieces === [] ? $top : array_last($pieces)->end;
        if ($contentBottom > $end + self::TOLERANCE) {
            $pieces[] = new FlowPiece($end, $contentBottom, true);
            if ($bottom > $contentBottom) {
                $pieces[] = new FlowPiece($contentBottom, $bottom);
            }
        } elseif ($pieces !== [] && array_last($pieces)->allowsBreakAfter && $bottom > $end + self::TOLERANCE) {
            $pieces[] = new FlowPiece($end, $bottom);
        } elseif ($pieces !== []) {
            array_last($pieces)->end = max($end, $bottom);
        }

        return $pieces;
    }

    /**
     * @param list<FlowPiece> $pieces
     * @return list<FlowPiece>
     */
    private static function merge(array $pieces): array
    {
        $solid = array_values(array_filter($pieces, static fn(FlowPiece $piece) => !$piece->isDivisible));
        usort($solid, static fn(FlowPiece $first, FlowPiece $second) => $first->start <=> $second->start);

        return self::join($solid);
    }

    /** @return list<FlowPiece> */
    private static function lines(BoxFragment $fragment, float $top): array
    {
        $style = $fragment->box->style;
        $orphans = (int) ($style['orphans'] ?? self::DEFAULT_LINES);
        $widows = (int) ($style['widows'] ?? self::DEFAULT_LINES);
        $count = count($fragment->lines);
        $widows = $count >= $orphans + $widows ? $widows : 1;
        $pieces = [];
        foreach ($fragment->lines as $index => [$start, $end]) {
            if ($index > 0 && ($index < $orphans || $count - $index < $widows)) {
                array_last($pieces)->end = $top + $end;
                array_last($pieces)->allowsBreakAfter = $index + 1 >= $orphans;
            } else {
                $pieces[] = new FlowPiece($top + $start, $top + $end, allowsBreakAfter: $index + 1 >= $orphans);
            }
        }

        return $pieces;
    }

    /**
     * @param list<FlowPiece> $pieces
     * @return list<FlowPiece>
     */
    private static function join(array $pieces): array
    {
        $joined = [];
        foreach ($pieces as $piece) {
            $last = array_last($joined);
            if ($last !== null && !$piece->isForced && ($piece->start < $last->end - self::TOLERANCE || ($piece->isAttached && !$piece->isDivisible))) {
                $last->end = max($last->end, $piece->end);
                $last->isDivisible = false;
            } else {
                $joined[] = $piece;
            }
        }

        return $joined;
    }
}
