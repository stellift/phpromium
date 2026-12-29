<?php

declare(strict_types=1);

namespace Phpromium\Layout\Painting;

use Phpromium\Layout\BoxGeometry;
use Phpromium\Layout\BoxPainter;
use Phpromium\Layout\Display\BoxItem;
use Phpromium\Layout\Display\BoxSlice;
use Phpromium\Layout\Display\DisplayList;
use Phpromium\Layout\Fragment\BoxFragment;
use Phpromium\Layout\Fragment\TextFragment;
use Phpromium\Layout\Markers\ListMarker;
use Phpromium\Layout\Markers\OutsideMarker;
use Phpromium\Layout\ReplacedRenderer;

final class DisplayListBuilder
{
    public readonly DisplayList $display;
    public readonly FragmentIndex $index;
    private readonly EffectStack $effects;
    private readonly BoxPainter $painter;
    private readonly ReplacedRenderer $replaced;
    private readonly TextPainter $text;
    /** @var list<PaintLayers> */
    private array $createdLayers = [];

    /** @param array<string,array> $images */
    public function __construct(array $images)
    {
        $this->display = new DisplayList();
        $this->index = new FragmentIndex();
        $this->effects = new EffectStack($this->display);
        $this->painter = new BoxPainter($this->display);
        $this->replaced = new ReplacedRenderer($this->display, $images);
        $this->text = new TextPainter($this->display);
    }

    public function build(BoxFragment $root): void
    {
        $group = new PaintGroup($root, $this->createLayers());
        $this->index->add($root);
        $this->collect($root, $group, new PaintScope());
        $this->paintContext($group);
        $this->effects->switchTo(null);
        $this->releaseLayers();
    }

    private function createLayers(): PaintLayers
    {
        return $this->createdLayers[] = new PaintLayers();
    }

    private function releaseLayers(): void
    {
        foreach ($this->createdLayers as $layers) {
            $layers->clear();
        }
        $this->createdLayers = [];
    }

    private function collect(BoxFragment $parent, PaintGroup $group, PaintScope $scope): void
    {
        foreach ($parent->children as $child) {
            $child->pageX = $parent->pageX + $child->x;
            $child->pageY = $parent->pageY + $child->y;
            if ($child instanceof TextFragment) {
                $child->effects = $scope->flow;
                if ($child->box->isVisible()) {
                    $group->inlines[] = $child;
                }
            } elseif ($child instanceof BoxFragment) {
                $this->collectBox($child, $parent, $group, $scope);
            }
        }
    }

    private function collectBox(BoxFragment $fragment, BoxFragment $parent, PaintGroup $group, PaintScope $scope): void
    {
        $box = $fragment->box;
        self::applyOffset($fragment, $parent, $scope);
        $isLayered = StackingStyle::isLayered($box);
        $outer = match ($box->position) {
            'absolute' => $scope->absolute,
            'fixed' => $scope->fixed,
            default => $scope->flow,
        };
        $positioned = $isLayered ? EffectChain::extend($outer, EffectFactory::position($fragment, $parent, $scope)) : $outer;
        $fragment->effects = $isLayered ? EffectChain::extend($positioned, EffectFactory::group($fragment)) : $positioned;
        $this->index->add($fragment);
        $isHidden = StackingStyle::isClippedAway($box);
        $group = $isHidden ? new PaintGroup($fragment, $this->createLayers()) : $this->assign($fragment, $group, $isLayered);
        if ($fragment->children !== []) {
            $this->collect($fragment, $group, self::innerScope($fragment, $scope, $fragment->effects !== $positioned));
        }
    }

    private function assign(BoxFragment $fragment, PaintGroup $group, bool $isLayered): PaintGroup
    {
        $box = $fragment->box;
        if ($isLayered) {
            $own = new PaintGroup($fragment, StackingStyle::createsContext($box) ? $this->createLayers() : $group->layers);
            $group->layers->add(StackingStyle::level($box), $own);

            return $own;
        }
        if ($box->isFloating) {
            return $group->floats[] = new PaintGroup($fragment, $group->layers);
        }
        if ($box->isInline) {
            $group->inlines[] = $fragment;

            return $group;
        }
        if ($box->isInlineLevel || $box->isItem) {
            $own = new PaintGroup($fragment, $group->layers);
            if ($box->isInlineLevel) {
                $group->inlines[] = $own;
            } else {
                $group->floats[] = $own;
            }

            return $own;
        }
        $group->blocks[] = $fragment;

        return $group;
    }

    private static function applyOffset(BoxFragment $fragment, BoxFragment $parent, PaintScope $scope): void
    {
        $box = $fragment->box;
        if ($box->position === 'relative') {
            $width = $parent->width - $parent->edges->horizontal;
            $height = $parent->hasDefiniteHeight ? $parent->height - $parent->edges->vertical : null;
            $fragment->pageX += $box->length('left', $width) ?? -($box->length('right', $width) ?? 0.0);
            $fragment->pageY += $box->length('top', $height) ?? -($box->length('bottom', $height) ?? 0.0);
        } elseif ($box->position === 'sticky' && $scope->scroller !== null) {
            self::stickInside($fragment, $parent, $scope->scroller);
        }
    }

    private static function stickInside(BoxFragment $fragment, BoxFragment $parent, BoxFragment $scroller): void
    {
        $box = $fragment->box;
        $node = $scroller->box->node;
        $viewTop = $scroller->pageY + $scroller->edges->borderTop + $node->scrollY;
        $viewLeft = $scroller->pageX + $scroller->edges->borderLeft + $node->scrollX;
        $top = $box->length('top', $scroller->visibleHeight());
        $bottom = $box->length('bottom', $scroller->visibleHeight());
        $left = $box->length('left', $scroller->visibleWidth());
        if ($bottom !== null) {
            $fragment->pageY = max($parent->pageY + $parent->edges->top, min($fragment->pageY, $viewTop + $scroller->visibleHeight() - $bottom - $fragment->height));
        }
        if ($top !== null) {
            $fragment->pageY = min(EffectFactory::stickyLimit($fragment, $parent), max($fragment->pageY, $viewTop + $top));
        }
        if ($left !== null) {
            $limit = $parent->pageX + $parent->width - $parent->edges->right - $fragment->width;
            $fragment->pageX = max($fragment->pageX, min($limit, $viewLeft + $left));
        }
    }

    private static function innerScope(BoxFragment $fragment, PaintScope $scope, bool $isGrouped): PaintScope
    {
        $box = $fragment->box;
        $clip = EffectFactory::clip($fragment);
        $contents = EffectChain::extend($fragment->effects, $clip);
        $containsFixed = $box->containsFixed();
        if ($contents === $scope->flow && !$containsFixed && !$box->isPositioned() && !$box->clips()) {
            return $scope;
        }
        $escape = $isGrouped ? $fragment->effects : null;

        return new PaintScope(
            $contents,
            $containsFixed || $box->isPositioned() ? $contents : $escape ?? $scope->absolute,
            $containsFixed ? $contents : $escape ?? $scope->fixed,
            $box->isScrollContainer() ? $fragment : ($box->position === 'fixed' ? null : $scope->scroller),
            $scope->isInsideFixed || $box->position === 'fixed',
            $scope->hasFixedContainer || $containsFixed,
        );
    }

    private function paintContext(PaintGroup $group): void
    {
        $this->paintBox($group->root);
        if ($group->root->box->isReplaced) {
            return;
        }
        $ownsLayers = $group->root->box->node->tag === 'html' || StackingStyle::createsContext($group->root->box);
        foreach ($ownsLayers ? $group->layers->below() : [] as $layer) {
            $this->paintContext($layer);
        }
        $this->paintGroup($group);
        foreach ($ownsLayers ? $group->layers->above() : [] as $layer) {
            $this->paintContext($layer);
        }
    }

    private function paintGroup(PaintGroup $group): void
    {
        foreach ($group->blocks as $block) {
            $this->paintBox($block);
        }
        foreach ($group->floats as $float) {
            $this->paintBox($float->root);
            $this->paintGroup($float);
        }
        foreach ($group->inlines as $inline) {
            if ($inline instanceof PaintGroup) {
                $this->paintBox($inline->root);
                $this->paintGroup($inline);
            } elseif ($inline instanceof TextFragment) {
                $this->effects->switchTo($inline->effects);
                $this->text->paint($inline);
            } else {
                $this->paintInlineBox($inline);
            }
        }
    }

    private function paintInlineBox(BoxFragment $fragment): void
    {
        if (self::isDecorated($fragment)) {
            $this->paintBox($fragment);
        }
    }

    private function slice(BoxFragment $fragment): ?BoxSlice
    {
        $pieces = $this->index->of($fragment->box->node);
        if (count($pieces) < 2 || ($fragment->box->style['box-decoration-break'] ?? '') === 'clone') {
            return null;
        }
        $widths = array_map(static fn(BoxFragment $piece) => $piece->width, $pieces);
        $position = array_search($fragment, $pieces, true);

        return $position === false ? null : new BoxSlice(array_sum(array_slice($widths, 0, $position)), array_sum($widths));
    }

    private static function isDecorated(BoxFragment $fragment): bool
    {
        $style = $fragment->box->style;
        $edges = $fragment->edges;

        return isset($style['background-color']) || isset($style['background-image']) || isset($style['box-shadow'])
            || $edges->borderTop + $edges->borderBottom + $edges->borderLeft + $edges->borderRight > 0;
    }

    private function paintBorderAroundLegend(BoxFragment $fragment, BoxGeometry $geometry, float $height): void
    {
        foreach (LegendGap::clipsAround($fragment) as $clip) {
            $this->effects->switchTo(EffectChain::extend($fragment->effects, $clip));
            $this->painter->addBorders($fragment->box->node, $geometry, $height);
        }
        $this->effects->switchTo($fragment->effects);
    }

    private function paintColumnRules(BoxFragment $fragment): void
    {
        $rule = ColumnRule::decorate($fragment->box);
        $width = ColumnRule::width($fragment->box);
        foreach ($fragment->columnRules as [$center, $top, $height]) {
            $this->painter->addBorders($rule, ColumnRule::geometry($fragment->pageX + $center, $fragment->pageY + $top, $width), $height);
        }
    }

    private function paintBox(BoxFragment $fragment): void
    {
        $box = $fragment->box;
        if ($box->isAnonymous) {
            return;
        }
        $this->effects->switchTo($fragment->effects);
        $geometry = $fragment->geometry();
        $height = $fragment->decoratedHeight();
        $background = $this->painter->addBackground($box->node, $geometry);
        $background->height = $height;
        if ($box->isInline && $background instanceof BoxItem && $background->decoration->layers !== []) {
            $background->slice = $this->slice($fragment);
        }
        if (!$box->isVisible()) {
            return;
        }
        if ($box->isReplaced) {
            $this->effects->switchTo(EffectChain::extend($fragment->effects, EffectFactory::clip($fragment)));
            $this->replaced->render($box->node, $geometry, $fragment->height);
            $this->effects->switchTo($fragment->effects);
        }
        $collapsed = $box->collapsedBorders;
        if ($collapsed !== null) {
            $this->painter->addBorders($collapsed->decorate($box->node), $collapsed->geometry($fragment), $collapsed->height($fragment));
        } elseif (NativeControlBorder::appliesTo($box)) {
            $this->painter->addBorders(NativeControlBorder::decorate($box->node), NativeControlBorder::geometry($geometry), $height);
        } elseif ($fragment->legend !== null) {
            $this->paintBorderAroundLegend($fragment, $geometry, $height);
        } else {
            $this->painter->addBorders($box->node, $geometry, $height);
        }
        if ($fragment->columnRules !== [] && ColumnRule::isRequestedBy($box)) {
            $this->paintColumnRules($fragment);
        }
        if (!$fragment->isContinuation && ListMarker::isShown($box) && !ListMarker::isInside($box)) {
            $this->display->add(OutsideMarker::create($fragment));
        }
    }
}
