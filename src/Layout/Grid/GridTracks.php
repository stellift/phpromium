<?php

declare(strict_types=1);

namespace Phpromium\Layout\Grid;

use Phpromium\Css\Length;
use Phpromium\Css\Stylesheet;

final class GridTracks
{
    private const REPEAT = '/repeat\(\s*([\w-]+)\s*,\s*((?:[^()]|\([^()]*\))*)\)/';
    private const LINE_NAMES = '/\[[^\]]*\]/';
    private const MAX_REPETITIONS = 50;
    private const DEFAULT_TRACK_WIDTH = 200;

    /** @var list<float> */
    private array $widths = [];
    /** @var list<float> */
    private array $fractions = [];

    public function __construct(string $template, private readonly float $fontSize, private readonly float $width, private readonly float $gap)
    {
        $expanded = preg_replace_callback(self::REPEAT, $this->expandRepeat(...), $template);
        foreach (Stylesheet::split(preg_replace(self::LINE_NAMES, '', $expanded), ' ') as $track) {
            $this->addTrack($track);
        }
        if ($this->widths === []) {
            $this->addTrack('1fr');
        }
        $this->distributeFreeSpace();
    }

    /** @param array{string,string,string} $match */
    private function expandRepeat(array $match): string
    {
        [, $count, $tracks] = $match;

        return str_repeat("$tracks ", is_numeric($count) ? max(1, min(self::MAX_REPETITIONS, (int) $count)) : $this->automaticRepetitions($tracks));
    }

    private function automaticRepetitions(string $tracks): int
    {
        $minimum = preg_match('/minmax\(\s*([^,]+)/', $tracks, $match) ? $match[1] : $tracks;
        $trackWidth = Length::resolve(trim($minimum), $this->fontSize, $this->width) ?: self::DEFAULT_TRACK_WIDTH;

        return max(1, (int) (($this->width + $this->gap) / ($trackWidth + $this->gap)));
    }

    private function addTrack(string $track): void
    {
        if (preg_match('/^minmax\(.*,\s*(.+)\)$/', $track, $match)) {
            $track = $match[1];
        }
        $width = Length::resolve($track, $this->fontSize, $this->width);
        $this->widths[] = $width ?? 0;
        $this->fractions[] = match (true) {
            preg_match('/^([\d.]+)fr$/', $track, $match) === 1 => (float) $match[1],
            $width === null => 1.0,
            default => 0.0,
        };
    }

    private function distributeFreeSpace(): void
    {
        $free = max(0, $this->width - array_sum($this->widths) - $this->gap * ($this->count() - 1));
        $total = array_sum($this->fractions);
        foreach ($this->fractions as $index => $fraction) {
            if ($fraction > 0) {
                $this->widths[$index] = $free * $fraction / $total;
            }
        }
    }

    public function count(): int
    {
        return count($this->widths);
    }

    public function offset(int $column): float
    {
        return array_sum(array_slice($this->widths, 0, $column));
    }

    public function spanWidth(int $column, int $span): float
    {
        return array_sum(array_slice($this->widths, $column, $span)) + $this->gap * ($span - 1);
    }
}
