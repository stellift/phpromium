<?php

declare(strict_types=1);

namespace Phpromium\Layout\Inline;

use Phpromium\Layout\Box;
use Phpromium\Layout\Fragment\BoxFragment;
use Phpromium\Layout\Fragment\Fragment;
use Phpromium\Layout\Fragment\OutOfFlowFragment;
use Phpromium\Layout\Fragment\TextFragment;

final class LineBuilder
{
    /** @var list<Box> */
    private array $openBoxes = [];
    /** @var list<InlineState> */
    private array $states = [];
    /** @var list<array{Fragment,string,float}> */
    private array $lineRelative = [];
    private float $x = 0.0;
    public private(set) float $ascent = 0.0;
    private float $descent = 0.0;
    private float $spaceExpansion = 0.0;

    public function __construct(private readonly BoxFragment $container, private readonly float $containerWidth, private readonly bool $ignoresStruts = false) {}

    /** @param list<InlineItem> $items */
    public function build(array $items, float $left, float $top, float $free, bool $isLast, ?Box $break = null): float
    {
        $root = new InlineState($this->container->box, InlineMetrics::of($this->container->box), 0.0);
        $this->states = [$root];
        $this->lineRelative = [];
        $this->ascent = $this->ignoresStruts ? -INF : $root->metrics->ascent;
        $this->descent = $this->ignoresStruts ? -INF : $root->metrics->descent;
        $this->x = $left + $this->alignmentOffset($free);
        $this->spaceExpansion = $isLast ? 0.0 : $this->justifiedExpansion($items, $free);
        foreach ($this->openBoxes as $box) {
            $this->pushState($box, false);
        }
        foreach ($items as $item) {
            $this->place($item);
        }
        if ($this->ignoresStruts) {
            $this->settleHeight($break);
        }
        while (count($this->states) > 1) {
            $this->popState(false);
        }
        $height = $this->lineHeight();
        $this->attach($root->children, $top, $height);

        return $height;
    }

    private function settleHeight(?Box $break): void
    {
        if ($break !== null && $this->ascent === -INF) {
            $this->extend(InlineMetrics::of($break), end($this->states)->shift);
        }
        if ($this->ascent === -INF) {
            $this->ascent = $this->descent = 0.0;
        }
    }

    private function extend(InlineMetrics $metrics, float $shift): void
    {
        $this->ascent = max($this->ascent, $metrics->ascent - $shift);
        $this->descent = max($this->descent, $metrics->descent + $shift);
    }

    /** @param list<InlineItem> $items */
    public function buildEmpty(array $items, float $left, float $top, float $free): void
    {
        $start = count($this->container->children);
        $this->build($items, $left, $top, $free, true);
        self::flatten(array_slice($this->container->children, $start), $top);
    }

    /** @param list<Fragment> $fragments */
    private static function flatten(array $fragments, float $top): void
    {
        foreach ($fragments as $fragment) {
            if ($fragment instanceof BoxFragment && $fragment->box->isInline) {
                $fragment->y = $top;
                $fragment->height = 0.0;
                self::flatten($fragment->children, 0.0);
            }
        }
    }

    /** @param list<Fragment> $children */
    private function attach(array $children, float $top, float $height): void
    {
        $baseline = $top + $this->ascent;
        foreach ($children as $child) {
            $child->y += $baseline;
            $this->container->add($child);
        }
        foreach ($this->lineRelative as [$fragment, $edge, $extent]) {
            $fragment->y += match ($edge) {
                'top' => -$this->ascent,
                'below' => $height - $this->ascent,
                default => $height - $this->ascent - $extent,
            };
        }
    }

    private function lineHeight(): float
    {
        $height = $this->ascent + $this->descent;
        foreach ($this->lineRelative as [, $edge, $extent]) {
            if ($extent > $height) {
                $this->ascent += $edge === 'bottom' ? $extent - $height : 0.0;
                $height = $extent;
            }
        }

        return $height;
    }

    private function place(InlineItem $item): void
    {
        switch ($item->kind) {
            case InlineKind::Open:
                $this->x += $item->box->margin('left', 0);
                $this->pushState($item->box, true);
                $this->x += $item->box->edges(0)->left;
                $this->openBoxes[] = $item->box;
                break;
            case InlineKind::Close:
                array_pop($this->openBoxes);
                $this->popState(true);
                $this->x += $item->width;
                break;
            case InlineKind::Atomic:
                $this->placeAtomic($item);
                break;
            case InlineKind::Absolute:
                $this->placeOutOfFlow($item->box);
                break;
            default:
                $this->placeText($item);
        }
    }

    private function pushState(Box $box, bool $isStart): void
    {
        $parent = end($this->states);
        $parent->lastText = null;
        $metrics = InlineMetrics::of($box);
        $shift = VerticalAlignment::inlineShift($box, $metrics, $parent);
        $this->states[] = new InlineState($box, $metrics, $shift, $this->x, $isStart);
        $edges = $box->edges(0);
        if (!$this->ignoresStruts || $edges->horizontal + $edges->vertical > 0) {
            $this->extend($metrics, $shift);
        }
    }

    private function popState(bool $isEnd): void
    {
        $state = array_pop($this->states);
        end($this->states)->addChild($state->close($this->x, $isEnd));
    }

    private function placeText(InlineItem $item): void
    {
        $state = end($this->states);
        $width = $item->width;
        if ($item->kind === InlineKind::Space) {
            $width += $this->spaceExpansion;
        }
        if ($item->text !== '') {
            if ($state->lastText?->box === $item->box && $this->spaceExpansion === 0.0 && $state->metrics->wordSpacing === 0.0) {
                $state->lastText->text .= $item->text;
                $state->lastText->width += $width;
            } else {
                $metrics = InlineMetrics::of($item->box);
                $text = new TextFragment($item->box, $width, $metrics->contentAscent + $metrics->contentDescent, $item->text, $metrics->font, $metrics->contentAscent);
                $state->addChild($text->moveTo($this->x, $state->shift - $metrics->contentAscent));
                $state->lastText = $text;
                if ($this->ignoresStruts) {
                    $this->extend($state->metrics, $state->shift);
                }
            }
        } else {
            $state->lastText = null;
        }
        $this->x += $width;
    }

    private function placeAtomic(InlineItem $item): void
    {
        $box = $item->box;
        $state = end($this->states);
        $marginTop = $box->margin('top', $this->containerWidth);
        $marginBottom = $box->margin('bottom', $this->containerWidth);
        $height = $item->fragment->height + $marginTop + $marginBottom;
        $x = $this->x + $box->margin('left', $this->containerWidth);
        if (VerticalAlignment::isLineRelative($box)) {
            $fragment = $item->fragment->moveTo($x, $marginTop);
            $this->lineRelative[] = [$fragment, VerticalAlignment::keyword($box), $height];
        } else {
            $baseline = VerticalAlignment::baselineOf($item->fragment, $marginBottom) + $marginTop;
            $top = VerticalAlignment::atomicTop($box, $state, $baseline, $height);
            $fragment = $item->fragment->moveTo($x, $top + $marginTop);
            $this->ascent = max($this->ascent, -$top);
            $this->descent = max($this->descent, $top + $height);
        }
        $state->addChild($fragment);
        $this->x += $item->width;
    }

    private function placeOutOfFlow(Box $box): void
    {
        $isInline = str_starts_with($box->node->style['display'] ?? '', 'inline');
        $hasContent = array_any($this->states, static fn(InlineState $state) => $state->hasContent());
        $fragment = new OutOfFlowFragment($box);
        $fragment->moveTo($isInline ? $this->x : $this->container->edges->left, 0.0);
        $this->lineRelative[] = [$fragment, $isInline || !$hasContent ? 'top' : 'below', 0.0];
        end($this->states)->addChild($fragment);
    }

    /** @param list<InlineItem> $items */
    private function justifiedExpansion(array $items, float $free): float
    {
        if ($free <= 0 || $this->container->box->style['text-align'] !== 'justify') {
            return 0.0;
        }
        $spaces = count(array_filter($items, static fn(InlineItem $item) => $item->kind === InlineKind::Space));

        return $spaces === 0 ? 0.0 : $free / $spaces;
    }

    private function alignmentOffset(float $free): float
    {
        return match ($this->container->box->style['text-align']) {
            'center', '-webkit-center' => max(0.0, $free / 2),
            'right', 'end', '-webkit-right' => max(0.0, $free),
            default => 0.0,
        };
    }
}
