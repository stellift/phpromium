<?php

declare(strict_types=1);

namespace Phpromium\Layout\Inline;

use Phpromium\Layout\Box;

final class WordRun
{
    public readonly float $width;
    public readonly float $widest;

    /**
     * @param list<string> $words
     * @param list<float> $widths
     * @param list<float> $spaces
     */
    public function __construct(private readonly array $words, private readonly array $widths, private readonly array $spaces)
    {
        $this->width = array_sum($widths) + array_sum($spaces);
        $this->widest = max($widths);
    }

    public function count(): int
    {
        return count($this->words);
    }

    public function firstWidth(int $start): float
    {
        return $this->widths[$start];
    }

    /** @return array{InlineItem,int} */
    public function take(Box $box, int $start, float $available): array
    {
        $width = $this->widths[$start];
        $last = count($this->words) - 1;
        $end = $start;
        while ($end < $last && ($next = $width + $this->spaces[$end] + $this->widths[$end + 1]) <= $available) {
            $width = $next;
            $end++;
        }
        $text = $end === $start ? $this->words[$start] : implode(' ', $start === 0 && $end === $last ? $this->words : array_slice($this->words, $start, $end - $start + 1));

        return [new InlineItem(InlineKind::Word, $box, $width, $text), $end + 1];
    }

    public function spaceAfter(Box $box, int $index): InlineItem
    {
        return new InlineItem(InlineKind::Space, $box, $this->spaces[$index], ' ');
    }
}
