<?php

declare(strict_types=1);

namespace Phpromium\Web\Layout;

use Phpromium\Css\Viewport;
use Phpromium\Dom\Node;
use Phpromium\Web\ScriptHost;

final readonly class ElementRevealer
{
    public function __construct(private ScriptHost $host) {}

    public function reveal(Node $node, ScrollAlignment $block, ScrollAlignment $inline): void
    {
        $isFixed = ($node->style['position'] ?? '') === 'fixed';
        for ($parent = $node->renderedParent(); !$isFixed && $parent !== null && $parent->isElement() && $parent->tag !== 'html'; $parent = $parent->renderedParent()) {
            $this->revealInside($parent, $node, $block, $inline);
            $isFixed = ($parent->style['position'] ?? '') === 'fixed';
        }
        if (!$isFixed) {
            [, $top, , $height] = $this->host->bounds($node);
            $this->host->requestScroll($this->host->scroll + $block->distance($top - $this->host->scroll, $height, Viewport::$height));
        }
    }

    private function revealInside(Node $scroller, Node $node, ScrollAlignment $block, ScrollAlignment $inline): void
    {
        $this->host->refreshLayout();
        $layout = $this->host->page->layout;
        if (!$layout->isScrollContainer($scroller)) {
            return;
        }
        [$left, $top, $width, $height] = $this->host->bounds($node);
        [$outerLeft, $outerTop] = $this->host->bounds($scroller);
        [$borderLeft, $borderTop] = $layout->clientOrigin($scroller) ?? [0.0, 0.0];
        [$visibleWidth, $visibleHeight] = $layout->clientSize($scroller) ?? [0.0, 0.0];
        $x = $scroller->scrollX + $inline->distance($left - $outerLeft - $borderLeft, $width, $visibleWidth);
        $y = $scroller->scrollY + $block->distance($top - $outerTop - $borderTop, $height, $visibleHeight);
        if ($layout->scrollTo($scroller, $x, $y)) {
            $this->host->markScrolled($scroller);
        }
    }
}
