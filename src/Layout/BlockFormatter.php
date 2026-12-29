<?php

declare(strict_types=1);

namespace Phpromium\Layout;

use Phpromium\Dom\Node;
use Phpromium\Layout\Inline\InlineFormatter;

final class BlockFormatter extends Formatter
{
    /** @var list<Node> */
    private array $inlineRun = [];
    private float $pendingMargin = 0.0;

    public function format(): float
    {
        $style = $this->container->style;
        if ($style['display'] === 'list-item' && $style['list-style-type'] !== 'none') {
            $this->context->display->add(ListMarker::create($this->container, $this->x, $this->y));
        }
        if (!BoxType::hasBlock($this->container)) {
            return $this->formatInline($this->container->children, $this->y);
        }
        $top = $this->y;
        $this->placeChildren($this->container->children);
        $this->flushInlineRun();

        return $this->y + $this->pendingMargin - $top;
    }

    /** @param list<Node> $nodes */
    private function formatInline(array $nodes, float $y): float
    {
        return (new InlineFormatter($this->context, $this->boxes, $this->container, $this->x, $y, $this->width))->format($nodes);
    }

    /** @param list<Node> $children */
    private function placeChildren(array $children): void
    {
        foreach ($children as $child) {
            if (BoxType::isHidden($child)) {
                continue;
            }
            if (BoxType::isOutOfFlow($child)) {
                $this->inlineRun[] = $child;
            } elseif (!BoxType::isInlineLevel($child)) {
                $this->flushInlineRun();
                $this->placeBlock($child);
            } elseif (BoxType::isTransparent($child) && BoxType::hasBlock($child)) {
                $this->flushInlineRun();
                $this->placeChildren($child->children);
                $this->flushInlineRun();
            } else {
                $this->inlineRun[] = $child;
            }
        }
    }

    private function flushInlineRun(): void
    {
        $run = $this->inlineRun;
        $this->inlineRun = [];
        if (!array_any($run, self::isMeaningful(...))) {
            return;
        }
        $height = $this->formatInline($run, $this->y + $this->pendingMargin);
        if ($height > 0) {
            $this->y += $this->pendingMargin + $height;
            $this->pendingMargin = 0.0;
        }
    }

    private static function isMeaningful(Node $node): bool
    {
        return $node->tag !== Node::TEXT || trim($node->text, " \t\r\n\f") !== '';
    }

    private function placeBlock(Node $node): void
    {
        $marginTop = BoxMetrics::lengthOrZero($node, 'margin-top', $this->width);
        $this->y += $marginTop < 0 ? $this->pendingMargin + $marginTop : max($this->pendingMargin, $marginTop);
        $this->y = $this->context->floats->clear($node, $this->y);
        $x = $this->x;
        $width = $this->width;
        if ($this->avoidsFloats($node)) {
            [$x, $right] = $this->findRoomBesideFloats($node);
            $width = $right - $x;
        }
        $this->y += $this->boxes->place($node, $x, $this->y, $width)->height;
        $this->pendingMargin = BoxMetrics::lengthOrZero($node, 'margin-bottom', $this->width);
    }

    private function avoidsFloats(Node $node): bool
    {
        return !$this->context->floats->isEmpty()
            && (!in_array($node->style['display'], ['block', 'list-item'], true) || ($node->style['overflow'] ?? 'visible') !== 'visible');
    }

    /** @return array{float,float} */
    private function findRoomBesideFloats(Node $node): array
    {
        $floats = $this->context->floats;
        [$left, $right] = $floats->freeRange($this->y, 1, $this->x, $this->width);
        $needed = min($this->width, $this->context->intrinsic->measure($node)[0]);
        while ($right - $left < $needed && ($next = $floats->nextBottom($this->y)) !== null) {
            $this->y = $next;
            [$left, $right] = $floats->freeRange($this->y, 1, $this->x, $this->width);
        }

        return [$left, $right];
    }
}
