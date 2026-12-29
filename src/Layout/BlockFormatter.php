<?php

declare(strict_types=1);

namespace Phpromium\Layout;

use Phpromium\Layout\Fragment\BoxFragment;

final class BlockFormatter extends Formatter
{
    private float $y = 0.0;
    private CollapsedMargin $margin;
    private bool $isAtTop;
    private bool $ignoresQuirkyMargin;

    public function format(): float
    {
        $this->margin = new CollapsedMargin();
        $this->ignoresQuirkyMargin = $this->box->dropsQuirkyMargins();
        $this->isAtTop = MarginCollapser::escapesTop($this->box, $this->context->tree, $this->space->width);
        foreach ($this->context->tree->children($this->box) as $child) {
            if ($this->context->lineClamp?->isExhausted()) {
                break;
            }
            match (true) {
                $child->isAbsolute => $this->addOutOfFlow($child, $this->x, $this->top + $this->y + $this->pendingMargin()),
                $child->isFloating => $this->placeFloating($child, $this->top + $this->y + $this->pendingMargin()),
                default => $this->placeBlock($child),
            };
        }
        if (MarginCollapser::escapesBottom($this->box, $this->space, $this->fragment->edges)) {
            $isClamped = $this->y < $this->space->minHeight || $this->y > $this->space->maxHeight;
            $this->isAtTop || $isClamped || $this->fragment->marginAfter->merge($this->margin);

            return $this->y;
        }

        $this->ignoresQuirkyMargin = $this->ignoresQuirkyMargin || $this->box->dropsQuirkyMargins();

        return max(0.0, $this->y + $this->pendingMargin());
    }

    private function pendingMargin(): float
    {
        return $this->isAtTop ? 0.0 : ($this->ignoresQuirkyMargin ? $this->margin->withoutQuirky() : $this->margin)->value();
    }

    private function placeBlock(Box $child): void
    {
        $this->margin->merge(MarginCollapser::before($child, $this->context->tree, $this->space->width));
        $y = $this->y + $this->pendingMargin();
        $originY = $this->context->originY + $this->top;
        $cleared = $this->context->floats->clear($child, $y + $originY) - $originY;
        $hasClearance = $cleared > $y;
        if ($hasClearance) {
            $y = $cleared;
            $this->isAtTop = false;
        }
        [$x, $available] = [$this->x, $this->space->width];
        if ($child->isIsolated && !$this->context->floats->isEmpty()) {
            [$y, $x, $available] = $this->findRoomBesideFloats($child, $y);
        }
        $fragment = $this->layoutChild($child, $x, $y, $available);
        $fragment = $fragment->moveTo($x + $this->horizontalOffset($child, $fragment, $available), $this->top + $y);
        $this->fragment->add($fragment);
        if (!$hasClearance && $this->isCollapsedThrough($fragment)) {
            $this->margin->merge($fragment->marginAfter);
            return;
        }
        $this->fragment->noteBaselines(
            $fragment->firstBaseline === null ? null : $fragment->y + $fragment->firstBaseline,
            $fragment->lastBaseline === null ? null : $fragment->y + ($child->isScrollContainer() ? $fragment->height : $fragment->lastBaseline),
        );
        $this->y = $y + $fragment->height;
        $this->margin = $fragment->marginAfter;
        $this->isAtTop = $this->ignoresQuirkyMargin = false;
    }

    private function isCollapsedThrough(BoxFragment $fragment): bool
    {
        return $fragment->height <= 0.0 && !$fragment->box->isIsolated && $fragment->edges->vertical <= 0.0;
    }

    private function layoutChild(Box $child, float $x, float $y, float $available): BoxFragment
    {
        $context = $this->context;
        [$originX, $originY] = [$context->originX, $context->originY];
        $context->originX += $x + $child->margin('left', $this->space->width);
        $context->originY += $this->top + $y;
        $fragment = $this->boxes->layout($child, new Constraints($this->space->width, $this->space->percentageHeight, $this->widthBesideFloats($child, $available)));
        [$context->originX, $context->originY] = [$originX, $originY];
        $fragment->marginAfter = clone $fragment->marginAfter;

        return $fragment;
    }

    private function widthBesideFloats(Box $child, float $available): ?float
    {
        if ($available >= $this->space->width || $child->isReplaced || self::hasOwnWidth($child)) {
            return null;
        }
        $free = max(0.0, $available - $child->margin('left', $this->space->width) - $child->margin('right', $this->space->width));

        return $child->display === 'table' ? $this->context->sizer->fitContent($child, $free) : $free;
    }

    private static function hasOwnWidth(Box $box): bool
    {
        return ($box->style['width'] ?? 'auto') !== 'auto';
    }

    private function widthNeededBesideFloats(Box $child): float
    {
        $width = $this->space->width;
        if ($child->isReplaced || ($child->display === 'table' && !self::hasOwnWidth($child))) {
            return min($width, $this->context->intrinsic->outerSizes($child)[0]);
        }
        if (self::hasOwnWidth($child)) {
            $margins = $child->margin('left', $width) + $child->margin('right', $width);

            return min($width, $margins + $this->context->sizer->width($child, new Constraints($width), $child->edges($width)));
        }

        return $child->length('min-width', $width) ?? 0.0;
    }

    private function horizontalOffset(Box $child, BoxFragment $fragment, float $available): float
    {
        $left = $child->margin('left', $this->space->width);
        $free = max(0.0, $available - $fragment->width - $left - $child->margin('right', $this->space->width));
        $isRightAuto = $child->hasAutoMargin('right');
        if ($child->hasAutoMargin('left')) {
            return $isRightAuto ? $free / 2 : $free;
        }

        return $left + match ($this->box->style['text-align'] ?? 'left') {
            '-webkit-center' => $isRightAuto ? 0.0 : $free / 2,
            '-webkit-right' => $isRightAuto ? 0.0 : $free,
            default => 0.0,
        };
    }

    /** @return array{float,float,float} */
    private function findRoomBesideFloats(Box $child, float $y): array
    {
        $floats = $this->context->floats;
        $originX = $this->context->originX;
        $originY = $this->context->originY + $this->top;
        $width = $this->space->width;
        $needed = $this->widthNeededBesideFloats($child);
        [$left, $right] = $floats->freeRange($y + $originY, 1, $originX + $this->x, $width);
        while ($right - $left < $needed && ($next = $floats->nextBottom($y + $originY)) !== null) {
            $y = $next - $originY;
            [$left, $right] = $floats->freeRange($next, 1, $originX + $this->x, $width);
        }

        return [$y, $left - $originX, $right - $left];
    }
}
