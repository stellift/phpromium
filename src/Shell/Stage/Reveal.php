<?php

declare(strict_types=1);

namespace Phpromium\Shell\Stage;

use Phpromium\Graphics\PixelBounds;
use Phpromium\Shell\Dither\Bayer;
use Phpromium\Shell\Theme;

final class Reveal
{
    public const MOTION = 'reveal';
    public const DURATION = 0.55;
    private const RIM = 56;
    private const RINGS = 8;
    private const CELL = 2;
    private const STRIP = 16;

    /** @var list<string> */
    private array $to = [];
    private float $radius;
    private readonly float $reach;
    private readonly int $width;
    private readonly string $accent;

    /**
     * @param list<string> $from the pixels of the window before the change
     * @param PixelBounds $area the part of the window that changes
     * @param array{int,int,int,float} $accent
     */
    public function __construct(
        private readonly array $from,
        private readonly PixelBounds $area,
        private readonly int $x,
        private readonly int $y,
        private readonly bool $isOpening,
        array $accent,
    ) {
        $this->width = intdiv(strlen($from[0]), 4);
        $this->accent = Theme::pixels($accent, $this->width);
        $this->reach = hypot(max($x - $area->left, $area->right - $x), max($y - $area->top, $area->bottom - $y)) + self::RIM;
        $this->radius = $this->radiusAt(0);
    }

    private function radiusAt(float $progress): float
    {
        return $this->reach * ($this->isOpening ? $progress : 1 - $progress);
    }

    public function covers(PixelBounds $bounds): bool
    {
        return !$bounds->intersect($this->area)->isEmpty();
    }

    public function isReady(): bool
    {
        return $this->to !== [];
    }

    /** @param list<string> $rows the pixels of the window after the change */
    public function show(array $rows): void
    {
        $this->to = $rows;
    }

    /** @return list<string> what the window shows now */
    public function rows(): array
    {
        if ($this->to === []) {
            return $this->from;
        }
        $rows = $this->to;
        foreach ($this->mixed($this->area) as $index => $row) {
            $y = $this->area->top + $index;
            $rows[$y] = substr_replace($rows[$y], $row, $this->area->left * 4, strlen($row));
        }

        return $rows;
    }

    /**
     * @param list<PixelBounds> $damaged areas of the new image that changed since the last frame
     * @return iterable<array{list<string>,int,int}> rows with their left and top position
     */
    public function advance(float $progress, array $damaged = []): iterable
    {
        $previous = $this->radius;
        $this->radius = $this->radiusAt($progress);
        $outer = max($previous, $this->radius);
        $inner = min($previous, $this->radius) - self::RIM;
        if ($outer !== $inner + self::RIM) {
            for ($top = $this->area->top; $top < $this->area->bottom; $top += self::STRIP) {
                yield from $this->strip($top, min($this->area->bottom, $top + self::STRIP), $outer, $inner);
            }
        }
        foreach ($damaged as $bounds) {
            $visible = $bounds->intersect($this->area);
            if (!$visible->isEmpty()) {
                yield [$this->mixed($visible), $visible->left, $visible->top];
            }
        }
    }

    /** @return iterable<array{list<string>,int,int}> */
    private function strip(int $top, int $bottom, float $outer, float $inner): iterable
    {
        $nearest = max($top - $this->y, $this->y - $bottom, 0);
        $farthest = max(abs($top - $this->y), abs($bottom - $this->y));
        $reach = self::halfWidth($outer, $nearest);
        if ($reach < 0) {
            return;
        }
        $reach += self::CELL;
        $hole = self::halfWidth($inner, $farthest) - self::CELL;
        $sides = $hole > 0
            ? [[$this->x - $reach, $this->x - $hole], [$this->x + $hole, $this->x + $reach]]
            : [[$this->x - $reach, $this->x + $reach]];
        foreach ($sides as [$left, $right]) {
            $bounds = PixelBounds::around($left, $top, $right, $bottom)->intersect($this->area);
            if (!$bounds->isEmpty()) {
                yield [$this->mixed($bounds), $bounds->left, $bounds->top];
            }
        }
    }

    public static function halfWidth(float $radius, float $distance): int
    {
        return $radius <= $distance ? -1 : (int) sqrt($radius * $radius - $distance * $distance);
    }

    /** @return list<string> */
    private function mixed(PixelBounds $bounds): array
    {
        [$outside, $inside] = $this->isOpening ? [$this->from, $this->to] : [$this->to, $this->from];
        $offset = $bounds->left * 4;
        $length = ($bounds->right - $bounds->left) * 4;
        $accent = substr($this->accent, 0, $length);
        $rows = [];
        $line = -1;
        $rim = $core = '';
        for ($y = $bounds->top; $y < $bounds->bottom; $y++) {
            if (intdiv($y, self::CELL) !== $line) {
                $line = intdiv($y, self::CELL);
                [$rim, $core] = $this->masks($y, $bounds->left, $bounds->right);
            }
            $row = substr($outside[$y], $offset, $length);
            $row ^= ($row ^ $accent) & $rim;
            $rows[] = $row ^ ($row ^ substr($inside[$y], $offset, $length)) & $core;
        }

        return $rows;
    }

    /** @return array{string,string} where the accent covers the outer image, and where the inner image covers both */
    private function masks(int $y, int $left, int $right): array
    {
        $distance = abs(intdiv($y, self::CELL) * self::CELL + self::CELL / 2 - $this->y);
        $edges = [];
        for ($ring = 0; $ring <= self::RINGS; $ring++) {
            $half = self::halfWidth($this->radius - $ring * self::RIM / self::RINGS, $distance);
            $edges[] = $half < 0 ? null : [
                max($left, min($right, intdiv($this->x - $half, self::CELL) * self::CELL)),
                max($left, min($right, intdiv($this->x + $half, self::CELL) * self::CELL)),
            ];
        }
        $middle = intdiv(self::RINGS, 2);

        return [
            $this->mask(array_slice($edges, 0, $middle + 1), $y, $left, $right),
            $this->mask(array_slice($edges, $middle), $y, $left, $right),
        ];
    }

    /** @param non-empty-list<?array{int,int}> $edges from the outer ring to the inner one */
    private function mask(array $edges, int $y, int $left, int $right): string
    {
        $before = $after = '';
        [$start, $end] = $edges[0] ?? [$right, $right];
        $before = str_repeat("\0", ($start - $left) * 4);
        $after = str_repeat("\0", ($right - $end) * 4);
        $rings = count($edges) - 1;
        for ($ring = 1; $ring <= $rings; $ring++) {
            $row = Bayer::mask((int) (Bayer::LEVELS * ($ring - 0.5) / $rings), $y, $this->width, self::CELL);
            if ($edges[$ring] === null) {
                return $before . substr($row, $start * 4, ($end - $start) * 4) . $after;
            }
            [$innerStart, $innerEnd] = $edges[$ring];
            if ($innerStart > $start) {
                $before .= substr($row, $start * 4, ($innerStart - $start) * 4);
            }
            if ($end > $innerEnd) {
                $after = substr($row, $innerEnd * 4, ($end - $innerEnd) * 4) . $after;
            }
            [$start, $end] = [$innerStart, $innerEnd];
        }

        return $before . str_repeat("\xff", ($end - $start) * 4) . $after;
    }
}
