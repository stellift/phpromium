<?php

declare(strict_types=1);

namespace Phpromium\Layout\Inline;

use Phpromium\Layout\Box;
use Phpromium\Layout\BoxTree;
use Phpromium\Layout\TextStyle;

final class InlineItemCollector
{
    private const WHITESPACE = " \t\r\n\f";
    private const SPLIT_FLAGS = PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY;
    private const TAB = '        ';

    /** @var list<InlineItem> */
    private array $items = [];
    private string $lastWord = '';
    private bool $canBreakAfterWord = false;

    private function __construct(private readonly BoxTree $tree) {}

    /** @return list<InlineItem> */
    public static function collect(Box $container, BoxTree $tree): array
    {
        if ($container->inlineItems === null) {
            $collector = new self($tree);
            $collector->addBoxes($tree->children($container), $container);
            $container->inlineItems = $collector->items;
        }

        return $container->inlineItems;
    }

    /** @param list<Box> $boxes */
    private function addBoxes(array $boxes, Box $parent): void
    {
        foreach ($boxes as $box) {
            if (!$box->isText && !$box->isInline) {
                $this->lastWord = '';
            }
            match (true) {
                $box->isText => $this->addText($box, $parent),
                $box->node->tag === 'br' => $this->items[] = new InlineItem(InlineKind::LineBreak, $box),
                $box->node->tag === 'wbr' => $this->items[] = new InlineItem(InlineKind::Word, $box, breaksBefore: true),
                $box->isAbsolute => $this->items[] = new InlineItem(InlineKind::Absolute, $box),
                $box->isFloating => $this->items[] = new InlineItem(InlineKind::Floating, $box),
                $box->isInline => $this->addInlineBox($box, $parent),
                default => $this->items[] = new InlineItem(InlineKind::Atomic, $box, wraps: self::wraps($parent)),
            };
        }
    }

    private static function wraps(Box $box): bool
    {
        return !in_array($box->style['white-space'], ['nowrap', 'pre'], true) && !str_contains($box->style['text-wrap'] ?? '', 'nowrap');
    }

    private function addInlineBox(Box $box, Box $parent): void
    {
        $edges = $box->edges(0);
        $this->items[] = new InlineItem(InlineKind::Open, $box, $box->margin('left', 0) + $edges->left);
        $this->addBoxes($this->tree->children($box), $box);
        $this->items[] = new InlineItem(InlineKind::Close, $box, $box->margin('right', 0) + $edges->right);
        $this->canBreakAfterWord = $this->canBreakAfterWord || self::wraps($parent);
    }

    private function addText(Box $box, Box $parent): void
    {
        $text = TextStyle::transform($box->node->text, $box->style);
        $whiteSpace = $box->style['white-space'];
        $isPreserved = $whiteSpace === 'pre' || $whiteSpace === 'pre-wrap' || $whiteSpace === 'break-spaces';
        $breaksAnywhere = ($box->style['word-break'] ?? $parent->style['word-break'] ?? '') === 'break-all';
        $wraps = self::wraps($box) && !str_contains($parent->style['text-wrap'] ?? '', 'nowrap');
        if (!$isPreserved && $whiteSpace !== 'pre-line') {
            $this->addCollapsedText($box, $text, $wraps, $breaksAnywhere);
            return;
        }
        foreach (explode("\n", str_replace("\r", '', $text)) as $index => $line) {
            if ($index > 0) {
                $this->items[] = new InlineItem(InlineKind::LineBreak, $box);
                $this->lastWord = '';
            }
            if ($isPreserved) {
                $this->addPreservedLine($box, str_replace("\t", self::TAB, $line), $wraps, $breaksAnywhere);
            } else {
                $this->addCollapsedText($box, $line, $wraps, $breaksAnywhere);
            }
        }
    }

    private function addPreservedLine(Box $box, string $line, bool $wraps, bool $breaksAnywhere): void
    {
        $metrics = InlineMetrics::of($box);
        if (!$wraps) {
            if ($line !== '') {
                $this->items[] = new InlineItem(InlineKind::Word, $box, $metrics->width($line), $line, false);
            }
            return;
        }
        foreach (preg_split('/( +)/', $line, -1, self::SPLIT_FLAGS) as $part) {
            if ($part[0] === ' ') {
                $this->items[] = new InlineItem(InlineKind::PreservedSpace, $box, $metrics->width($part), $part);
                $this->lastWord = '';
            } else {
                $this->addWord($box, $metrics, $part, true, $breaksAnywhere);
            }
        }
    }

    private function addCollapsedText(Box $box, string $text, bool $wraps, bool $breaksAnywhere): void
    {
        $metrics = InlineMetrics::of($box);
        $isSplittable = $wraps && ($breaksAnywhere || WordSplitter::hasBreaks($text));
        $space = new InlineItem(InlineKind::Space, $box, $metrics->width(' '), ' ', $wraps);
        $parts = preg_split('/([ \t\r\n\f]+)/', $text, -1, self::SPLIT_FLAGS);
        [$afterLetter, $beforeLetter] = $metrics->font->spaceKerning();
        foreach ($parts as $index => $part) {
            if (strspn($part, self::WHITESPACE) > 0) {
                $kerning = isset($parts[$index - 1], $parts[$index + 1])
                    ? ($afterLetter[$parts[$index - 1][-1]] ?? 0.0) + ($beforeLetter[$parts[$index + 1][0]] ?? 0.0)
                    : 0.0;
                $this->items[] = $kerning === 0.0 ? $space : new InlineItem(InlineKind::Space, $box, $space->width + $kerning * $metrics->size, ' ', $wraps);
                $this->lastWord = '';
            } else {
                $this->addWord($box, $metrics, $part, $wraps, $breaksAnywhere, $isSplittable);
            }
        }
    }

    private function addWord(Box $box, InlineMetrics $metrics, string $word, bool $wraps, bool $breaksAnywhere, bool $isSplittable = true): void
    {
        $breaksBefore = $this->lastWord !== '' && $this->canBreakAfterWord && WordSplitter::breaksBetween($this->lastWord, $word);
        $this->lastWord = $word;
        $this->canBreakAfterWord = $wraps;
        if (!$wraps || !$isSplittable) {
            $this->items[] = new InlineItem(InlineKind::Word, $box, $metrics->width($word), $word, $wraps, $breaksBefore);
            return;
        }
        foreach (WordSplitter::split($word, $breaksAnywhere) as $index => $part) {
            $this->items[] = new InlineItem(InlineKind::Word, $box, $metrics->width($part), $part, true, $index > 0 || $breaksBefore);
        }
    }
}
