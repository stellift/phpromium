<?php

declare(strict_types=1);

namespace Phpromium\Layout\Inline;

use Phpromium\Layout\Box;
use Phpromium\Layout\BoxTree;
use Phpromium\Layout\Markers\InsideMarker;
use Phpromium\Layout\TextStyle;

final class InlineItemCollector
{
    private const MIN_RUN = 3;
    private const ROUNDING = 0.01;
    private const SPLIT_FLAGS = PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY;

    /** @var list<InlineItem> */
    private array $items = [];
    private string $lastWord = '';
    private bool $canBreakAfterWord = false;
    private float $preservedWidth = 0.0;
    private bool $isAfterMarker = false;

    private function __construct(private readonly BoxTree $tree, private readonly Box $container) {}

    /** @return list<InlineItem> */
    public static function collect(Box $container, BoxTree $tree): array
    {
        if ($container->inlineItems === null) {
            $collector = new self($tree, $container);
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
            $this->isAfterMarker = isset($box->node->attributes[InsideMarker::FLAG]);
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
                $this->preservedWidth = 0.0;
            }
            if ($isPreserved) {
                $this->addTabbedLine($box, $line, $wraps, $breaksAnywhere);
            } else {
                $this->addCollapsedText($box, $line, $wraps, $breaksAnywhere);
            }
        }
    }

    private function addTabbedLine(Box $box, string $line, bool $wraps, bool $breaksAnywhere): void
    {
        $metrics = InlineMetrics::of($box);
        foreach (explode("\t", $line) as $index => $part) {
            if ($index > 0) {
                $width = $this->tabWidth($box);
                $this->items[] = new InlineItem($wraps ? InlineKind::PreservedSpace : InlineKind::Word, $box, $width, '', $wraps);
                $this->preservedWidth += $width;
                $this->lastWord = '';
            }
            $this->addPreservedLine($box, $part, $wraps, $breaksAnywhere);
            $this->preservedWidth += $metrics->width($part);
        }
    }

    private function tabWidth(Box $box): float
    {
        $size = $box->style['tab-size'] ?? '8';
        $space = InlineMetrics::of($this->container)->width(' ');
        $stop = is_numeric($size) ? $size * $space : $box->length('tab-size', 0) ?? 0.0;
        if ($stop <= 0) {
            return 0.0;
        }
        $width = $stop - fmod($this->preservedWidth + self::ROUNDING, $stop) + self::ROUNDING;

        return $width < $space / 2 ? $width + $stop : $width;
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
        if ($this->isAfterMarker) {
            $text = ltrim($text, " \t\r\n\f");
        }
        $words = preg_split('/[ \t\r\n\f]+/', $text);
        $last = count($words) - 1;
        $spaces = $this->spaces($box, $metrics, $words, $wraps);
        $canRun = $wraps && !$breaksAnywhere && $metrics->wordSpacing === 0.0 && $last > self::MIN_RUN && ($box->style['text-align'] ?? '') !== 'justify';
        for ($index = 0; $index <= $last; $index++) {
            if ($index > 0) {
                $this->items[] = $spaces[$index - 1];
                $this->lastWord = '';
            }
            if ($canRun && $index > 0 && ($end = $this->runEnd($words, $index, $isSplittable)) - $index >= self::MIN_RUN) {
                $this->addRun($box, $metrics, array_slice($words, $index, $end - $index), array_slice($spaces, $index, $end - $index - 1));
                $index = $end - 1;
            } elseif ($words[$index] !== '') {
                $this->addWord($box, $metrics, $words[$index], $wraps, $breaksAnywhere, $isSplittable);
            }
        }
    }

    /**
     * @param list<string> $words
     * @return list<InlineItem>
     */
    private function spaces(Box $box, InlineMetrics $metrics, array $words, bool $wraps): array
    {
        $count = count($words) - 1;
        if ($count === 0) {
            return [];
        }
        $space = new InlineItem(InlineKind::Space, $box, $metrics->width(' '), ' ', $wraps);
        $spaces = array_fill(0, $count, $space);
        [$afterLetter, $beforeLetter] = $metrics->font->spaceKerning();
        if ($afterLetter === [] && $beforeLetter === []) {
            return $spaces;
        }
        for ($index = 0; $index < $count; $index++) {
            if ($words[$index] !== '' && $words[$index + 1] !== '') {
                $kerning = ($afterLetter[$words[$index][-1]] ?? 0.0) + ($beforeLetter[$words[$index + 1][0]] ?? 0.0);
                if ($kerning !== 0.0) {
                    $spaces[$index] = new InlineItem(InlineKind::Space, $box, $space->width + $kerning * $metrics->size, ' ', $wraps);
                }
            }
        }

        return $spaces;
    }

    /** @param list<string> $words */
    private function runEnd(array $words, int $start, bool $isSplittable): int
    {
        $last = count($words) - 1;
        if (!$isSplittable) {
            return $last;
        }
        $end = $start;
        while ($end < $last && !WordSplitter::hasBreaks($words[$end])) {
            $end++;
        }

        return $end;
    }

    /**
     * @param list<string> $words
     * @param list<InlineItem> $spaces
     */
    private function addRun(Box $box, InlineMetrics $metrics, array $words, array $spaces): void
    {
        $run = new WordRun($words, array_map($metrics->width(...), $words), array_column($spaces, 'width'));
        $this->items[] = new InlineItem(InlineKind::Run, $box, $run->width, run: $run);
        $this->canBreakAfterWord = true;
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
