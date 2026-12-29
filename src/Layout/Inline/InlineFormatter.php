<?php

declare(strict_types=1);

namespace Phpromium\Layout\Inline;

use Phpromium\Dom\Node;
use Phpromium\Layout\BoxLayout;
use Phpromium\Layout\BoxMetrics;
use Phpromium\Layout\LayoutContext;

final class InlineFormatter
{
    private const TOLERANCE = 0.5;

    private readonly LineBox $lineBox;
    /** @var list<InlinePiece> */
    private array $line = [];
    private float $lineWidth = 0.0;
    private ?InlinePiece $pendingSpace = null;
    private bool $hasContent = false;
    private bool $followsWord = false;
    private float $left;
    private float $right;

    public function __construct(
        private readonly LayoutContext $context,
        private readonly BoxLayout $boxes,
        Node $container,
        private readonly float $x,
        private float $y,
        private readonly float $width,
    ) {
        $this->lineBox = new LineBox($context->display, $container->style);
    }

    /** @param list<Node> $nodes */
    public function format(array $nodes): float
    {
        $top = $this->y;
        $this->updateRange();
        foreach (InlinePieceCollector::collect($nodes) as $piece) {
            $this->process($piece);
        }
        if ($this->hasContent) {
            $this->breakLine();
        }

        return $this->y - $top;
    }

    private function process(InlinePiece $piece): void
    {
        match ($piece->kind) {
            InlineKind::Word => $this->addContent($piece),
            InlineKind::Space => $this->addSpace($piece),
            InlineKind::Indent => $this->append($piece),
            InlineKind::Box => $this->addContent($this->placeBox($piece->node)),
            InlineKind::LineBreak => $this->forceBreak($piece->node),
            InlineKind::Anchor => $this->context->recordAnchor($piece->node, $this->y),
            InlineKind::Floating => $this->addFloating($piece->node),
            InlineKind::Absolute => $this->boxes->placeAbsolute($piece->node, $this->left + $this->lineWidth, $this->y),
        };
    }

    private function updateRange(): void
    {
        [$this->left, $this->right] = $this->context->floats->freeRange($this->y, $this->lineBox->strut, $this->x, $this->width);
    }

    private function breakLine(): void
    {
        $this->y += $this->lineBox->place($this->line, $this->left, $this->y, $this->right - $this->left, $this->lineWidth);
        $this->line = [];
        $this->lineWidth = 0.0;
        $this->pendingSpace = null;
        $this->hasContent = false;
        $this->followsWord = false;
        $this->updateRange();
    }

    private function forceBreak(Node $node): void
    {
        $this->breakLine();
        $this->y = $this->context->floats->clear($node, $this->y);
        $this->updateRange();
    }

    private function addSpace(InlinePiece $space): void
    {
        if ($this->hasContent) {
            $this->pendingSpace ??= $space;
        }
        $this->followsWord = false;
    }

    private function append(InlinePiece $piece): void
    {
        if ($this->pendingSpace !== null) {
            $this->line[] = $this->pendingSpace;
            $this->lineWidth += $this->pendingSpace->width;
            $this->pendingSpace = null;
        }
        $this->line[] = $piece;
        $this->lineWidth += $piece->width;
    }

    private function addContent(InlinePiece $piece): void
    {
        if ($this->hasContent && $this->canWrapBefore($piece) && !$this->fits($piece)) {
            $this->breakLine();
        }
        if (!$this->hasContent) {
            $this->moveBelowFloats($piece->width);
        }
        $this->append($piece);
        $this->hasContent = true;
        $this->followsWord = $piece->kind === InlineKind::Word;
    }

    private function canWrapBefore(InlinePiece $piece): bool
    {
        return !$this->followsWord && !in_array($piece->node->parent->style['white-space'] ?? '', ['nowrap', 'pre'], true);
    }

    private function fits(InlinePiece $piece): bool
    {
        return $this->lineWidth + ($this->pendingSpace->width ?? 0) + $piece->width <= $this->right - $this->left + self::TOLERANCE;
    }

    private function moveBelowFloats(float $width): void
    {
        while ($width > $this->right - $this->left + self::TOLERANCE && ($next = $this->context->floats->nextBottom($this->y)) !== null) {
            $this->y = $next;
            $this->updateRange();
        }
    }

    private function addFloating(Node $node): void
    {
        $overflows = $this->hasContent && $this->lineWidth + $this->context->intrinsic->measure($node)[1] > $this->right - $this->left;
        $this->boxes->placeFloating($node, $this->x, $overflows ? $this->y + $this->lineBox->strut : $this->y, $this->width);
        $this->updateRange();
    }

    private function placeBox(Node $node): PlacedInlineBox
    {
        $start = $this->context->display->count();
        $placed = $this->boxes->place($node, 0, 0, $this->width, null, true);
        $marginTop = BoxMetrics::lengthOrZero($node, 'margin-top', $this->width);
        $height = $placed->height + $marginTop + BoxMetrics::lengthOrZero($node, 'margin-bottom', $this->width);

        return new PlacedInlineBox($node, $placed->outerWidth, $height, $marginTop, $this->context->display->takeFrom($start));
    }
}
