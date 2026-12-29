<?php

declare(strict_types=1);

namespace Phpromium\Layout;

use Phpromium\Dom\DocumentMode;
use Phpromium\Dom\Node;
use Phpromium\Layout\Display\DisplayItem;
use Phpromium\Layout\Fragment\BoxFragment;
use Phpromium\Layout\Markers\ListOrdinal;
use Phpromium\Layout\Painting\DisplayListBuilder;
use Phpromium\Layout\Painting\EffectChain;
use Phpromium\Layout\Painting\EffectMapper;
use Phpromium\Layout\Painting\FragmentIndex;

final class LayoutEngine
{
    /** @var list<DisplayItem> */
    public array $items = [];
    public float $height = 0;
    /** @var array<string,float> */
    public array $anchors = [];
    private ?BoxFragment $root = null;
    private FragmentIndex $index;

    /** @param array<string,array> $images */
    public function __construct(private readonly array $images, private readonly float $width, private readonly ?BoxMemory $memory = null) {}

    /** @param array<int,true> $unchanged by the object id of the nodes whose boxes the memory may keep */
    public function run(Node $root, array $unchanged = []): void
    {
        $collectsGarbage = gc_enabled();
        gc_disable();
        ListOrdinal::forget();
        $this->memory?->begin($unchanged);
        $box = $this->layout($root);
        $this->buildDisplayList();
        $this->memory === null ? $box->release() : $this->memory->finish($box, $this->root);
        if ($collectsGarbage) {
            gc_enable();
        }
    }

    private function layout(Node $root): Box
    {
        $context = new LayoutContext($this->images, $this->width, DocumentMode::isQuirky($root), DocumentMode::hasQuirkyLines($root), $this->memory);
        $boxes = new BoxLayout($context);
        $box = BoxTree::root($root);
        $fragment = $boxes->layout($box, new Constraints($this->width, $context->viewportHeight));
        if ($context->isQuirky) {
            ViewportStretch::apply($fragment, $this->width, $context->viewportHeight);
        }
        $this->root = $fragment->moveTo($box->margin('left', $this->width), $box->margin('top', $this->width));
        (new OutOfFlowLayout($context, $boxes))->run($this->root);
        $this->height = $this->root->y + max($this->root->height + $box->margin('bottom', $this->width), $this->root->overflowBottom);

        return $box;
    }

    public function repaint(): self
    {
        $repainted = clone $this;
        self::restyle($this->root);
        $repainted->buildDisplayList();

        return $repainted;
    }

    private static function restyle(BoxFragment $fragment): void
    {
        $fragment->box->restyle();
        foreach ($fragment->children as $child) {
            $child instanceof BoxFragment ? self::restyle($child) : $child->box->restyle();
        }
    }

    private function buildDisplayList(): void
    {
        $this->root->pageX = $this->root->x;
        $this->root->pageY = $this->root->y;
        $builder = new DisplayListBuilder($this->images);
        $builder->build($this->root);
        $this->items = $builder->display->items;
        $this->index = $builder->index;
        $this->anchors = $builder->index->anchors;
    }

    /** @return array{float,float,float,float} */
    public function bounds(Node $element, float $scroll = 0.0): array
    {
        $left = $top = INF;
        $right = $bottom = -INF;
        $mapper = new EffectMapper($scroll);
        $hasBox = ($element->style['display'] ?? '') !== 'contents';
        foreach ($hasBox ? $this->fragmentsUnder($element) : [] as $fragment) {
            foreach (self::corners($fragment) as [$x, $y]) {
                for ($chain = $fragment->effects; $chain !== null; $chain = $chain->parent) {
                    [$x, $y] = $mapper->toPage($chain->push, $x, $y);
                }
                $left = min($left, $x);
                $top = min($top, $y);
                $right = max($right, $x);
                $bottom = max($bottom, $y);
            }
        }

        return $left === INF ? [0.0, 0.0, 0.0, 0.0] : [$left, $top, $right - $left, $bottom - $top];
    }

    /** @return list<BoxFragment> */
    private function fragmentsUnder(Node $element): array
    {
        $own = $this->index->of($element);

        return $own !== [] || $element->tag === Node::TEXT || ($element->style['display'] ?? 'none') === 'none'
            ? $own
            : array_merge(...array_map($this->fragmentsUnder(...), $element->renderedChildren()));
    }

    /** @return list<array{float,float}> */
    private static function corners(BoxFragment $fragment): array
    {
        $right = $fragment->pageX + $fragment->width;
        $bottom = $fragment->pageY + $fragment->height;
        $isTransformed = array_any(EffectChain::pushes($fragment->effects), static fn($push) => $push->transform !== null);

        return $isTransformed
            ? [[$fragment->pageX, $fragment->pageY], [$right, $fragment->pageY], [$fragment->pageX, $bottom], [$right, $bottom]]
            : [[$fragment->pageX, $fragment->pageY], [$right, $bottom]];
    }

    /** @return ?array{float,float} */
    public function scrollSize(Node $element): ?array
    {
        $fragment = $this->index->of($element)[0] ?? null;

        return $fragment === null ? null : [$fragment->scrollableWidth(), $fragment->scrollableHeight()];
    }

    public function isScrollContainer(Node $element): bool
    {
        return ($this->index->of($element)[0] ?? null)?->box->isScrollContainer() ?? false;
    }

    /** @return ?array{float,float} */
    public function clientOrigin(Node $element): ?array
    {
        $edges = ($this->index->of($element)[0] ?? null)?->edges;

        return $edges === null ? null : [$edges->borderLeft, $edges->borderTop];
    }

    /** @return ?array{float,float} */
    public function clientSize(Node $element): ?array
    {
        $fragment = $this->index->of($element)[0] ?? null;

        return $fragment === null ? null : [$fragment->visibleWidth(), $fragment->visibleHeight()];
    }

    /** @return ?array{float,float} */
    public function contentSize(Node $element): ?array
    {
        $fragment = $this->index->of($element)[0] ?? null;
        $edges = $fragment?->box->edges($fragment->width);

        return $fragment === null ? null : [max(0.0, $fragment->width - $edges->horizontal), max(0.0, $fragment->height - $edges->vertical)];
    }

    public function scrollTo(Node $element, float $x, float $y): bool
    {
        $fragment = $this->index->of($element)[0] ?? null;
        if ($fragment === null || !$fragment->box->isScrollContainer()) {
            return false;
        }
        $x = max(0.0, min($x, $fragment->scrollableWidth() - $fragment->visibleWidth()));
        $y = max(0.0, min($y, $fragment->scrollableHeight() - $fragment->visibleHeight()));
        if (abs($x - $element->scrollX) < 1 && abs($y - $element->scrollY) < 1) {
            return false;
        }
        $element->scrollX = $x;
        $element->scrollY = $y;
        $this->buildDisplayList();

        return true;
    }

    public function scrollInnermost(Node $target, float $dx, float $dy): ?Node
    {
        for ($node = $target; $node !== null; $node = $node->renderedParent()) {
            $box = ($this->index->of($node)[0] ?? null)?->box;
            if ($box === null || $box->overflow($dx === 0.0 ? 'y' : 'x') === 'hidden') {
                continue;
            }
            if ($this->scrollTo($node, $node->scrollX + $dx, $node->scrollY + $dy)) {
                return $node;
            }
        }

        return null;
    }
}
