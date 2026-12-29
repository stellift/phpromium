<?php

declare(strict_types=1);

namespace Phpromium\Layout;

use Phpromium\Layout\Fragment\BoxFragment;
use Phpromium\Layout\Fragment\OutOfFlowFragment;

final class OutOfFlowLayout
{
    public function __construct(private readonly LayoutContext $context, private readonly BoxLayout $boxes) {}

    public function run(BoxFragment $root): void
    {
        $viewport = new ContainingBlock(0.0, 0.0, $this->context->viewportWidth, $this->context->viewportHeight);
        $this->visit($root, $root->x, $root->y, $viewport, $viewport);
    }

    private function visit(BoxFragment $fragment, float $x, float $y, ContainingBlock $absolute, ContainingBlock $fixed): void
    {
        $box = $fragment->box;
        if ($fragment->hasOutOfFlow) {
            if ($box->containsFixed()) {
                $absolute = $fixed = ContainingBlock::paddingBox($fragment, $x, $y);
            } elseif ($box->isPositioned()) {
                $absolute = ContainingBlock::paddingBox($fragment, $x, $y);
            }
        }
        $left = $top = $right = $bottom = 0.0;
        foreach ($fragment->children as $index => $child) {
            if ($child instanceof OutOfFlowFragment) {
                $fragment->placeholders[$index] = $child;
                $block = $child->box->position === 'fixed' ? $fixed : $absolute;
                $child = $fragment->children[$index] = $this->place($child, $block->areaFor($child->box), $x, $y);
            }
            $childRight = $child->width;
            $childBottom = $child->height;
            $childLeft = $childTop = 0.0;
            if ($child instanceof BoxFragment) {
                $this->visit($child, $x + $child->x, $y + $child->y, $absolute, $fixed);
                if ($child->box->position === 'fixed') {
                    continue;
                }
                if (!$child->box->clips()) {
                    $childLeft = $child->overflowLeft;
                    $childTop = $child->overflowTop;
                    $childRight = max($childRight, $child->overflowRight);
                    $childBottom = max($childBottom, $child->overflowBottom);
                }
            }
            $left = min($left, $child->x + $childLeft);
            $top = min($top, $child->y + $childTop);
            $right = max($right, $child->x + $childRight);
            $bottom = max($bottom, $child->y + $childBottom);
        }
        $fragment->overflowLeft = $left;
        $fragment->overflowTop = $top;
        $fragment->overflowRight = $right;
        $fragment->overflowBottom = $bottom;
    }

    private function place(OutOfFlowFragment $placeholder, ContainingBlock $block, float $parentX, float $parentY): BoxFragment
    {
        $box = $placeholder->box;
        $left = $box->length('left', $block->width);
        $right = $box->length('right', $block->width);
        $top = $box->length('top', $block->height);
        $bottom = $box->length('bottom', $block->height);
        $fragment = $this->boxes->layout($box, $this->constraints($box, $block, $left, $right, $top, $bottom, $parentX + $placeholder->x - $block->x));
        $staticX = $parentX - $block->x + $placeholder->x + ($placeholder->width - $fragment->width - $box->margin('left', $block->width) - $box->margin('right', $block->width)) * $placeholder->horizontalAlignment;
        $staticY = $parentY - $block->y + $placeholder->y + ($placeholder->height - $fragment->height - $box->margin('top', $block->width) - $box->margin('bottom', $block->width)) * $placeholder->verticalAlignment;
        $x = self::offset($box, $block->width, 'left', 'right', $left, $right, $block->width - $fragment->width, $staticX);
        $y = self::offset($box, $block->width, 'top', 'bottom', $top, $bottom, $block->height - $fragment->height, $staticY);

        return $fragment->moveTo($block->x + $x - $parentX, $block->y + $y - $parentY);
    }

    private function constraints(Box $box, ContainingBlock $block, ?float $left, ?float $right, ?float $top, ?float $bottom, float $staticX): Constraints
    {
        $edges = $box->edges($block->width);
        $sizer = $this->context->sizer;
        $width = $height = null;
        if (!$box->isReplaced && $top !== null && $bottom !== null && ($box->style['height'] ?? 'auto') === 'auto' && self::fills($box, 'align-self')) {
            [$minimum, $maximum] = $sizer->heightLimits($box, $block->height, $edges);
            $free = $block->height - $top - $bottom - $box->margin('top', $block->width) - $box->margin('bottom', $block->width);
            $height = max($minimum, min($maximum, $free));
        }
        if (!$box->isReplaced && ($box->style['width'] ?? 'auto') === 'auto') {
            $margins = $box->margin('left', $block->width) + $box->margin('right', $block->width);
            $isStretched = $left !== null && $right !== null && self::fills($box, 'justify-self');
            $hasRatio = isset($box->style['aspect-ratio']) && $box->aspectRatio() !== null;
            if ($isStretched || !$hasRatio) {
                $inset = $left === null && $right === null ? $staticX : ($left ?? 0.0) + ($right ?? 0.0);
                $available = max($edges->horizontal, $block->width - $inset - $margins);
                $width = $sizer->limitWidth($box, $isStretched ? $available : $sizer->fitContent($box, $available), $block->width, $edges);
            }
        }

        return new Constraints($block->width, $block->height, $width, $height, true);
    }

    private static function fills(Box $box, string $property): bool
    {
        return Alignment::stretches($box->style[$property] ?? 'normal');
    }

    private static function offset(Box $box, float $marginBase, string $startSide, string $endSide, ?float $start, ?float $end, float $free, float $static): float
    {
        $marginStart = $box->margin($startSide, $marginBase);
        $marginEnd = $box->margin($endSide, $marginBase);
        if ($start !== null && $end !== null) {
            return self::offsetBetween($box, $startSide, $endSide, $start, $free - $marginStart - $marginEnd, $free - $start - $end - $marginStart - $marginEnd) + $marginStart;
        }

        return match (true) {
            $start !== null => $start + $marginStart,
            $end !== null => $free - $end - $marginEnd,
            default => $static + $marginStart,
        };
    }

    private static function offsetBetween(Box $box, string $startSide, string $endSide, float $start, float $outerFree, float $free): float
    {
        if ($box->hasAutoMargin($startSide)) {
            return $start + max(0.0, $free) / ($box->hasAutoMargin($endSide) ? 2 : 1);
        }
        $fraction = $box->hasAutoMargin($endSide) ? 0.0 : Alignment::fraction($box->style[$startSide === 'left' ? 'justify-self' : 'align-self'] ?? 'normal');
        if ($fraction === 0.0 || $free >= 0) {
            return $start + max(0.0, $free) * $fraction;
        }

        return $outerFree < 0 ? 0.0 : max(0.0, min($outerFree, $start + $free * $fraction));
    }
}
