<?php

declare(strict_types=1);

namespace Phpromium\Layout\Flex;

use Phpromium\Layout\Alignment;
use Phpromium\Layout\Constraints;
use Phpromium\Layout\Formatter;
use Phpromium\Layout\Fragment\OutOfFlowFragment;

final class FlexFormatter extends Formatter
{
    private const TOLERANCE = 0.01;

    private bool $isRow;
    private bool $isReversed;
    private bool $isSingleLine;
    private bool $isCrossReversed;
    private float $crossTotal = 0.0;
    private float $mainGap;
    private float $crossGap;
    private FlexItemFactory $factory;

    public function format(): float
    {
        $height = $this->placeLines($this->breakLines());
        $this->placeOutOfFlow($height);

        return $height;
    }

    public function measureColumnLines(): float
    {
        $lines = $this->breakLines();
        $width = ($this->box->length('column-gap', 0) ?? 0.0) * max(0, count($lines) - 1);
        foreach ($lines as $line) {
            $width += max(0.0, ...array_map(fn(FlexItem $item) => $this->context->intrinsic->outerSizes($item->box)[1], $line->items));
        }

        return $width;
    }

    /** @return list<FlexLine> */
    private function breakLines(): array
    {
        $style = $this->box->style;
        $direction = $style['flex-direction'] ?? (($style['-webkit-box-orient'] ?? '') === 'vertical' ? 'column' : 'row');
        $wrap = $style['flex-wrap'] ?? 'nowrap';
        $this->isRow = !str_starts_with($direction, 'column');
        $this->isReversed = str_ends_with($direction, 'reverse');
        $this->isSingleLine = !str_starts_with($wrap, 'wrap');
        $this->isCrossReversed = $wrap === 'wrap-reverse';
        $this->mainGap = $this->gap($this->isRow);
        $this->crossGap = $this->gap(!$this->isRow);
        $this->factory = new FlexItemFactory($this->context, $this->boxes, $this->box, $this->space, $this->isRow, $this->isSingleLine);
        $this->context->isHeightQueried = $this->context->isHeightQueried || str_contains($style['row-gap'] ?? '', '%');
        $items = [];
        foreach ($this->context->tree->children($this->box) as $box) {
            if (!$box->isAbsolute) {
                $items[] = $this->factory->create($box);
            }
        }
        $limit = $this->isRow ? $this->space->width : $this->space->height ?? $this->space->maxHeight;

        return FlexLine::breakItems($items, $limit, $this->mainGap, !$this->isSingleLine);
    }

    private function gap(bool $isHorizontal): float
    {
        return $isHorizontal
            ? $this->box->length('column-gap', $this->space->width) ?? 0.0
            : $this->box->length('row-gap', $this->space->percentageHeight ?? 0.0) ?? 0.0;
    }

    /** @param list<FlexLine> $lines */
    private function placeLines(array $lines): float
    {
        $mainSize = $this->mainSize($lines);
        foreach ($lines as $line) {
            $line->resolveLengths($mainSize);
            $this->layoutItems($line);
        }
        $crossSize = $this->crossTotal = $this->resolveCrossSizes($lines);
        $free = $crossSize - array_sum(array_column($lines, 'crossSize')) - $this->crossGap * max(0, count($lines) - 1);
        [$offset, $spacing] = $this->isSingleLine || $lines === []
            ? [0.0, 0.0]
            : Alignment::distribute($this->crossKeyword($this->box->style['align-content'] ?? 'normal'), $free, count($lines), $this->isCrossReversed);
        foreach ($lines as $line) {
            $this->placeLine($line, $offset, $mainSize);
            $offset += $line->crossSize + $this->crossGap + $spacing;
        }

        return $this->isRow ? $crossSize : $mainSize;
    }

    private function crossKeyword(string $value): string
    {
        return $this->isCrossReversed ? Alignment::flipPhysical($value) : $value;
    }

    /** @param list<FlexLine> $lines */
    private function mainSize(array $lines): float
    {
        if ($this->isRow) {
            return $this->space->width;
        }
        $content = array_reduce($lines, static fn(float $size, FlexLine $line) => max($size, $line->hypotheticalSize()), 0.0);

        return $this->space->height ?? max($this->space->minHeight, min($this->space->maxHeight, $content));
    }

    private function layoutItems(FlexLine $line): void
    {
        $height = $this->space->height;
        foreach ($line->items as $item) {
            $isFilling = $this->isRow && $this->isSingleLine && $height !== null && $this->canStretch($item);
            $item->fragment = $this->boxes->layout($item->box, $this->constraints($item, $isFilling ? $this->stretchedHeight($item, $height) : null));
            $item->crossSize = ($this->isRow ? $item->fragment->height : $item->fragment->width) + $item->crossMargins;
            $this->context->isHeightQueried = $this->context->isHeightQueried || $item->fragment->hasRelativeHeights;
        }
    }

    private function constraints(FlexItem $item, ?float $crossSize): Constraints
    {
        if ($this->isRow) {
            return new Constraints($this->space->width, $this->space->percentageHeight, $item->target, $crossSize);
        }
        $constraints = $this->factory->columnConstraints($item->box, $item->alignment, $item->crossMargins, $item->target);

        return $crossSize === null ? $constraints : new Constraints($this->space->width, $this->space->percentageHeight, $crossSize, $item->target, hasIndefiniteHeight: $constraints->hasIndefiniteHeight);
    }

    private function canStretch(FlexItem $item): bool
    {
        $box = $item->box;
        [$dimension, $start, $end] = $this->isRow ? ['height', 'top', 'bottom'] : ['width', 'left', 'right'];

        return Alignment::stretches($item->alignment) && !$box->hasAutoMargin($start) && !$box->hasAutoMargin($end)
            && ($box->style[$dimension] ?? 'auto') === 'auto'
            && !($box->isReplaced && $this->isRow === false) && !(isset($box->style['aspect-ratio']) && $box->aspectRatio() !== null && !$this->isRow);
    }

    private function stretchedHeight(FlexItem $item, float $available): float
    {
        $edges = $item->box->edges($this->space->width);
        [$minimum, $maximum] = $this->context->sizer->heightLimits($item->box, $this->space->percentageHeight, $edges);

        return max($minimum, min($maximum, $available - $item->crossMargins));
    }

    /** @param list<FlexLine> $lines */
    private function resolveCrossSizes(array $lines): float
    {
        foreach ($lines as $line) {
            $this->measureLine($line);
        }
        $definite = $this->isRow ? $this->space->height : $this->space->width;
        if ($this->isSingleLine) {
            $size = $definite ?? max($this->space->minHeight, min($this->space->maxHeight, $lines[0]->crossSize ?? 0.0));
            if ($lines !== []) {
                $lines[0]->crossSize = $size;
            }

            return $size;
        }
        $total = array_sum(array_column($lines, 'crossSize')) + $this->crossGap * max(0, count($lines) - 1);
        $size = $definite ?? max($this->space->minHeight, min($this->space->maxHeight, $total));
        if ($size > $total && $lines !== [] && Alignment::stretches($this->box->style['align-content'] ?? 'normal')) {
            foreach ($lines as $line) {
                $line->crossSize += ($size - $total) / count($lines);
            }
        }

        return $size;
    }

    private function measureLine(FlexLine $line): void
    {
        $descent = 0.0;
        foreach ($line->items as $item) {
            if ($this->isRow && $item->alignment === 'baseline') {
                $ascent = $this->baseline($item);
                $line->ascent = max($line->ascent, $ascent);
                $descent = max($descent, $item->crossSize - $ascent);
            } else {
                $line->crossSize = max($line->crossSize, $item->crossSize);
            }
        }
        $line->crossSize = max($line->crossSize, $line->ascent + $descent);
    }

    private function baseline(FlexItem $item): float
    {
        return $item->box->margin('top', $this->space->width) + ($item->fragment->firstBaseline ?? $item->fragment->height);
    }

    private function placeLine(FlexLine $line, float $cross, float $mainSize): void
    {
        $free = $line->free($mainSize);
        [$startSide, $endSide] = $this->isRow ? ['left', 'right'] : ['top', 'bottom'];
        $autoMargins = 0;
        foreach ($line->items as $item) {
            $autoMargins += (int) $item->box->hasAutoMargin($startSide) + (int) $item->box->hasAutoMargin($endSide);
        }
        $autoMargin = $autoMargins > 0 ? max(0.0, $free) / $autoMargins : 0.0;
        [$main, $spacing] = Alignment::distribute($autoMargins > 0 && $free > 0 ? 'normal' : $this->justification(), $free, count($line->items), $this->isReversed);
        foreach ($line->items as $item) {
            $before = $item->box->hasAutoMargin($startSide) ? $autoMargin : $item->box->margin($startSide, $this->space->width);
            $after = $item->box->hasAutoMargin($endSide) ? $autoMargin : $item->box->margin($endSide, $this->space->width);
            [$leading, $trailing] = $this->isReversed ? [$after, $before] : [$before, $after];
            $main += $leading;
            $position = $this->isReversed ? $mainSize - $main - $item->target : $main;
            $this->placeItem($item, $line, $position, $cross);
            $main += $item->target + $trailing + $this->mainGap + $spacing;
        }
    }

    private function justification(): string
    {
        $value = $this->box->style['justify-content'] ?? match ($this->box->style['-webkit-box-pack'] ?? '') {
            'center' => 'center',
            'end' => 'flex-end',
            'justify' => 'space-between',
            default => 'normal',
        };
        if (!$this->isReversed) {
            return $value;
        }

        return Alignment::flipPhysical($value);
    }

    private function placeItem(FlexItem $item, FlexLine $line, float $main, float $cross): void
    {
        $this->stretch($item, $line);
        $cross += $this->crossOffset($item, $line);
        if ($this->isCrossReversed) {
            $cross = $this->crossTotal - $cross - ($item->crossSize - $item->crossMargins);
        }
        $fragment = $this->isRow
            ? $item->fragment->moveTo($this->x + $main, $this->top + $cross)
            : $item->fragment->moveTo($this->x + $cross, $this->top + $main);
        $this->fragment->add($fragment);
        if (!$this->isRow || $item === $line->items[0]) {
            $baseline = $fragment->y + ($fragment->firstBaseline ?? $fragment->height);
            $this->fragment->noteBaselines($baseline, $baseline);
        }
    }

    private function stretch(FlexItem $item, FlexLine $line): void
    {
        $isFilled = abs($item->crossSize - $line->crossSize) < self::TOLERANCE && !$item->fragment->hasRelativeHeights;
        if ($isFilled || !$this->canStretch($item)) {
            return;
        }
        $size = $this->isRow
            ? $this->stretchedHeight($item, $line->crossSize)
            : $this->context->sizer->limitWidth($item->box, $line->crossSize - $item->crossMargins, $this->space->width, $item->box->edges($this->space->width));
        $item->fragment = $this->boxes->layout($item->box, $this->constraints($item, $size));
        $item->crossSize = $size + $item->crossMargins;
    }

    private function crossOffset(FlexItem $item, FlexLine $line): float
    {
        $sides = $this->isRow ? ['top', 'bottom'] : ['left', 'right'];
        [$startSide, $endSide] = $this->isCrossReversed ? array_reverse($sides) : $sides;
        $box = $item->box;
        $free = $line->crossSize - $item->crossSize;
        $margin = $box->margin($startSide, $this->space->width);
        if ($box->hasAutoMargin($startSide)) {
            return $margin + max(0.0, $free) / ($box->hasAutoMargin($endSide) ? 2 : 1);
        }
        if ($box->hasAutoMargin($endSide)) {
            return $margin;
        }
        if ($item->alignment === 'baseline') {
            return $margin + ($this->isRow ? $line->ascent - $this->baseline($item) : 0.0);
        }

        return $margin + $free * Alignment::fraction($this->crossKeyword($item->alignment));
    }

    private function placeOutOfFlow(float $height): void
    {
        $main = Alignment::fraction($this->justification());
        $main = $this->isReversed ? 1 - $main : $main;
        foreach ($this->context->tree->children($this->box) as $box) {
            if (!$box->isAbsolute) {
                continue;
            }
            $own = $box->style['align-self'] ?? 'auto';
            $cross = Alignment::fraction($this->crossKeyword($own === 'auto' ? $this->box->style['align-items'] ?? 'normal' : $own));
            $cross = $this->isCrossReversed ? 1 - $cross : $cross;
            $placeholder = new OutOfFlowFragment($box, $this->space->width, $height, $this->isRow ? $main : $cross, $this->isRow ? $cross : $main);
            $this->fragment->add($placeholder->moveTo($this->x, $this->top));
        }
    }
}
