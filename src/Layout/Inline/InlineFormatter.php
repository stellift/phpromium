<?php

declare(strict_types=1);

namespace Phpromium\Layout\Inline;

use Phpromium\Layout\Box;
use Phpromium\Layout\Constraints;
use Phpromium\Layout\Formatter;

final class InlineFormatter extends Formatter
{
    private readonly LineBreaker $breaker;
    private readonly LineBuilder $builder;
    private readonly float $strut;
    private readonly Box $styleSource;
    private float $y = 0.0;
    private float $left;
    private float $right;
    private float $indent;
    private bool $isFirstLine = true;
    private ?InlineItem $forcedBreak = null;

    public function format(): float
    {
        $this->breaker = new LineBreaker();
        $this->builder = new LineBuilder($this->fragment, $this->space->width, $this->context->hasQuirkyLines && $this->box->display !== 'list-item');
        $this->styleSource = $this->box->owner !== null && !$this->box->isItem ? $this->box->owner : $this->box;
        $this->strut = InlineMetrics::of($this->box)->lineHeight;
        $this->indent = $this->styleSource->length('text-indent', $this->space->width) ?? 0.0;
        $this->updateRange();
        foreach (InlineItemCollector::collect($this->box, $this->context->tree) as $item) {
            if ($this->context->lineClamp?->isExhausted()) {
                break;
            }
            if ($this->forcedBreak !== null && $item->kind !== InlineKind::Close) {
                $this->forceBreak($this->forcedBreak);
                if ($this->context->lineClamp?->isExhausted()) {
                    break;
                }
            }
            $this->process($item);
        }
        if ($this->forcedBreak !== null && !$this->context->lineClamp?->isExhausted()) {
            $this->forceBreak($this->forcedBreak);
        }
        $this->flushSegment();
        if ($this->context->lineClamp?->isExhausted()) {
            return $this->y;
        }
        if ($this->breaker->hasContent) {
            $this->breaker->endLine();
            $this->breaker->commitSegment();
            $this->finishLine(isLast: true, hasMore: false);
        } elseif ($this->breaker->line !== [] || $this->breaker->hasUncommittedItems()) {
            $this->breaker->commitSegment();
            $this->builder->buildEmpty($this->breaker->line, $this->left, $this->top + $this->y, $this->available());
        }

        return $this->y;
    }

    private function process(InlineItem $item): void
    {
        switch ($item->kind) {
            case InlineKind::Word:
                if ($item->breaksBefore && $this->breaker->hasSegment()) {
                    $openings = $this->breaker->takeTrailingOpenings();
                    $this->flushSegment();
                    array_map($this->breaker->add(...), $openings);
                }
                $this->breaker->add($item);
                break;
            case InlineKind::Run:
                $this->addRun($item->run, $item->box);
                break;
            case InlineKind::Space:
                if (!$item->wraps && $this->breaker->hasSegment()) {
                    $this->breaker->addUnbreakableSpace($item);
                    break;
                }
                $this->flushSegment();
                $this->breaker->addSpace($item);
                break;
            case InlineKind::PreservedSpace:
                $this->flushSegment();
                $this->breaker->addSpace($item);
                break;
            case InlineKind::Open:
            case InlineKind::Absolute:
                $this->breaker->add($item);
                break;
            case InlineKind::Close:
                $this->breaker->addClose($item);
                break;
            case InlineKind::Atomic:
                if ($item->wraps) {
                    $this->flushSegment();
                }
                $this->breaker->add($this->layoutAtomic($item));
                if ($item->wraps) {
                    $this->flushSegment();
                }
                break;
            case InlineKind::LineBreak:
                $this->forcedBreak = $item;
                break;
            case InlineKind::Floating:
                $this->addFloating($item->box);
                break;
        }
    }

    private function addRun(WordRun $run, Box $box): void
    {
        $breaker = $this->breaker;
        for ($index = 0, $count = $run->count(); $index < $count;) {
            if ($index > 0) {
                $breaker->addSpace($run->spaceAfter($box, $index - 1));
            }
            $free = $this->available() - $breaker->occupiedWidth() + LineBreaker::TOLERANCE;
            if ($breaker->hasContent && $run->firstWidth($index) > $free) {
                $this->finishLine(isLast: false, hasMore: true);
                if ($this->context->lineClamp?->isExhausted()) {
                    return;
                }
                $free = $this->available() - $breaker->occupiedWidth() + LineBreaker::TOLERANCE;
            }
            [$words, $index] = $run->take($box, $index, $free);
            $breaker->add($words);
            $this->flushSegment();
            if ($this->context->lineClamp?->isExhausted()) {
                return;
            }
        }
    }

    private function updateRange(): void
    {
        if ($this->context->floats->isEmpty()) {
            $this->left = $this->x;
            $this->right = $this->x + $this->space->width;
        } else {
            $originX = $this->context->originX;
            [$left, $right] = $this->context->floats->freeRange($this->pageY(), $this->strut, $originX + $this->x, $this->space->width);
            $this->left = $left - $originX;
            $this->right = $right - $originX;
        }
        $this->left += $this->isFirstLine ? $this->indent : 0.0;
    }

    private function pageY(): float
    {
        return $this->context->originY + $this->top + $this->y;
    }

    private function available(): float
    {
        return $this->right - $this->left;
    }

    private function flushSegment(): void
    {
        $breaker = $this->breaker;
        if (!$breaker->hasSegment()) {
            return;
        }
        if ($breaker->overflows($this->available())) {
            if ($breaker->canBreakBeforeSegment()) {
                $this->finishLine(isLast: false, hasMore: true);
                if ($this->context->lineClamp?->isExhausted()) {
                    $breaker->takeSegment();
                    return;
                }
            }
            if (!$breaker->hasContent) {
                $this->moveBelowFloats($breaker->segmentWidth());
            }
            if ($breaker->overflows($this->available())) {
                $this->splitSegment();
            }
        }
        $breaker->commitSegment();
    }

    private function moveBelowFloats(float $width): void
    {
        $floats = $this->context->floats;
        while ($width > $this->available() + LineBreaker::TOLERANCE && ($next = $floats->nextBottom($this->pageY())) !== null) {
            $this->y = $next - $this->context->originY - $this->top;
            $this->updateRange();
        }
    }

    private function splitSegment(): void
    {
        foreach ($this->breaker->takeSegment() as $item) {
            if ($item->kind === InlineKind::Close) {
                $this->breaker->addClose($item);
            } elseif ($item->kind === InlineKind::Word && $item->wraps && $this->breaksAnywhere($item->box)) {
                $this->splitWord($item);
            } else {
                $this->breaker->add($item);
            }
        }
    }

    private function breaksAnywhere(Box $text): bool
    {
        $parentStyle = $text->node->parent?->style ?? [];
        $wrap = $text->style['overflow-wrap'] ?? $parentStyle['overflow-wrap'] ?? $text->style['word-wrap'] ?? $parentStyle['word-wrap'] ?? '';
        $break = $text->style['word-break'] ?? $parentStyle['word-break'] ?? '';

        return $wrap === 'anywhere' || $wrap === 'break-word' || $break === 'break-word';
    }

    private function splitWord(InlineItem $item): void
    {
        $metrics = InlineMetrics::of($item->box);
        $text = $item->text;
        while ($text !== '' && !$this->context->lineClamp?->isExhausted()) {
            $rest = new InlineItem(InlineKind::Word, $item->box, $metrics->width($text), $text);
            $free = $this->available() - $this->breaker->occupiedWidth();
            $prefix = $rest->width <= $free ? $text : Ellipsis::fittingPrefix($rest, $free);
            if ($prefix === '' && !$this->breaker->hasContent && !$this->breaker->hasSegment()) {
                $prefix = WordSplitter::characters($text)[0];
            }
            if ($prefix !== '') {
                $this->breaker->add(new InlineItem(InlineKind::Word, $item->box, $metrics->width($prefix), $prefix));
            }
            $text = substr($text, strlen($prefix));
            if ($text !== '') {
                $this->breaker->commitSegment();
                $this->finishLine(isLast: false, hasMore: true);
            }
        }
    }

    private function finishLine(bool $isLast, bool $hasMore, ?Box $break = null): void
    {
        $this->breaker->endLine();
        $clamp = $this->context->lineClamp;
        $items = $this->breaker->line;
        $width = $this->breaker->width;
        if ($items !== [] && (($hasMore && $clamp?->isLastLine()) || ($width > $this->available() + LineBreaker::TOLERANCE && $this->showsEllipsis()))) {
            $fallback = new InlineItem(InlineKind::Word, $this->box);
            $items = Ellipsis::apply($items, $this->available(), $fallback);
            $width = array_sum(array_column($items, 'width'));
        }
        $top = $this->top + $this->y;
        $this->y += $this->builder->build($items, $this->left, $top, $this->available() - $width, $isLast, $break);
        if ($this->context->isInColumns) {
            $this->fragment->lines[] = [$top, $this->top + $this->y];
        }
        $this->fragment->noteBaselines($top + $this->builder->ascent, $top + $this->builder->ascent);
        $clamp?->consumeLine();
        $this->breaker->startLine();
        $this->isFirstLine = false;
        $this->updateRange();
    }

    private function showsEllipsis(): bool
    {
        return str_contains($this->styleSource->style['text-overflow'] ?? '', 'ellipsis') && $this->styleSource->overflow('x') !== 'visible';
    }

    private function forceBreak(InlineItem $item): void
    {
        $this->forcedBreak = null;
        $this->flushSegment();
        if ($this->context->lineClamp?->isExhausted()) {
            return;
        }
        $this->breaker->endLine();
        $this->breaker->commitSegment();
        $this->finishLine(isLast: true, hasMore: true, break: $item->box);
        $cleared = $this->context->floats->clear($item->box, $this->pageY());
        $this->y += $cleared - $this->pageY();
        $this->updateRange();
    }

    private function addFloating(Box $box): void
    {
        $occupied = $this->breaker->occupiedWidth();
        $overflows = $this->breaker->hasContent && $occupied + $this->context->intrinsic->outerSizes($box)[1] > $this->available();
        $this->placeFloating($box, $this->top + $this->y + ($overflows ? $this->strut : 0.0));
        $this->updateRange();
    }

    private function layoutAtomic(InlineItem $item): InlineItem
    {
        $width = $this->space->width;
        $box = $item->box;
        $fragment = $this->boxes->layout($box, new Constraints($width, $this->space->percentageHeight, shrinks: true));
        $outerWidth = $fragment->width + $box->margin('left', $width) + $box->margin('right', $width);

        return new InlineItem(InlineKind::Atomic, $box, $outerWidth, wraps: $item->wraps, fragment: $fragment);
    }
}
