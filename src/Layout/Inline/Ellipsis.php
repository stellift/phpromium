<?php

declare(strict_types=1);

namespace Phpromium\Layout\Inline;

final class Ellipsis
{
    private const TEXT = '…';

    /**
     * @param list<InlineItem> $items
     * @return list<InlineItem>
     */
    public static function apply(array $items, float $available, InlineItem $fallback): array
    {
        $kept = [];
        $width = 0.0;
        $isCut = false;
        $textItem = $fallback;
        foreach ($items as $item) {
            if ($item->kind === InlineKind::Open || $item->kind === InlineKind::Close) {
                $kept[] = $item;
                $width += $item->width;
                continue;
            }
            if ($isCut) {
                continue;
            }
            $textItem = $item->text === '' ? $textItem : $item;
            $mark = self::mark($textItem);
            if ($width + $item->width + $mark->width <= $available || ($width === 0.0 && $item->kind === InlineKind::Atomic)) {
                $kept[] = $item;
                $width += $item->width;
                continue;
            }
            array_push($kept, ...self::cut($item, $available - $width - $mark->width));
            $kept[] = $mark;
            $isCut = true;
        }
        if (!$isCut) {
            $kept[] = self::mark($textItem);
        }

        return $kept;
    }

    private static function mark(InlineItem $text): InlineItem
    {
        return new InlineItem(InlineKind::Word, $text->box, InlineMetrics::of($text->box)->width(self::TEXT), self::TEXT);
    }

    /** @return list<InlineItem> */
    private static function cut(InlineItem $item, float $available): array
    {
        if ($item->kind !== InlineKind::Word) {
            return [];
        }
        $text = self::fittingPrefix($item, $available);

        return $text === '' ? [] : [new InlineItem(InlineKind::Word, $item->box, InlineMetrics::of($item->box)->width($text), $text)];
    }

    public static function fittingPrefix(InlineItem $item, float $available): string
    {
        $metrics = InlineMetrics::of($item->box);
        $width = 0.0;
        $prefix = '';
        foreach (WordSplitter::characters($item->text) as $character) {
            $width += $metrics->width($character);
            if ($width > $available) {
                break;
            }
            $prefix .= $character;
        }

        return $prefix;
    }
}
