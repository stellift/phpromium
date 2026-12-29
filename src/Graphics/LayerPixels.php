<?php

declare(strict_types=1);

namespace Phpromium\Graphics;

use Closure;

final class LayerPixels implements PixelSource
{
    private const BYTES_PER_PIXEL = 4;
    private const CHANNELS = 0xff00ff;
    private const EDGE = 1e-6;

    /** @param list<string> $rows premultiplied BGRA pixels */
    public function __construct(public readonly int $width, public readonly int $height, public readonly array $rows) {}

    /** @param Closure(Canvas): void $paint */
    public static function capture(int $width, int $height, Closure $paint): self
    {
        $onWhite = new Canvas($width, $height);
        $paint($onWhite);
        $onBlack = new Canvas($width, $height);
        $onBlack->fillRect(0, 0, $width, $height, [0, 0, 0, 1.0]);
        $paint($onBlack);
        $rows = [];
        $colors = str_repeat("\xff\xff\xff\0", $width);
        $previous = [];
        $recovered = '';
        foreach ($onWhite->rows as $y => $whiteRow) {
            $current = [$whiteRow & $colors, $onBlack->rows[$y] & $colors];
            if ($current !== $previous) {
                $recovered = $current[0] === $current[1] ? $current[1] | ~$colors : self::recoverAlpha(...$current);
                $previous = $current;
            }
            $rows[] = $recovered;
        }

        return new self($width, $height, $rows);
    }

    private static function recoverAlpha(string $onWhite, string $onBlack): string
    {
        $blacks = unpack('V*', $onBlack);
        $pixels = [];
        foreach (unpack('V*', $onWhite) as $index => $white) {
            $black = $blacks[$index];
            $alpha = 255 - max(0, ($white >> 8 & 0xff) - ($black >> 8 & 0xff));
            $pixels[] = $alpha === 0 ? 0 : $alpha << 24 | $black;
        }

        return pack('V*', ...$pixels);
    }

    public function width(): int
    {
        return $this->width;
    }

    public function height(): int
    {
        return $this->height;
    }

    public function isOpaque(): bool
    {
        return false;
    }

    public function row(int $y): string
    {
        return $this->rows[$y];
    }

    public function movedBy(int $x, int $y): self
    {
        $size = $this->width * self::BYTES_PER_PIXEL;
        $empty = str_repeat("\0", $size);
        $padding = str_repeat("\0", min($this->width, abs($x)) * self::BYTES_PER_PIXEL);
        $rows = [];
        for ($row = 0; $row < $this->height; $row++) {
            $pixels = $this->rows[$row - $y] ?? $empty;
            $rows[] = $x >= 0 ? substr($padding . $pixels, 0, $size) : substr($pixels . $padding, -$size);
        }

        return new self($this->width, $this->height, $rows);
    }

    public function drawOn(Canvas $canvas, AffineTransform $toLayer): void
    {
        $toDevice = $toLayer->inverse();
        if ($toDevice === null) {
            return;
        }
        $area = PixelBounds::around(...$toDevice->boundsOf(0, 0, $this->width, $this->height))->intersect($canvas->clip);
        $rows = array_map(static fn(string $row) => array_values(unpack('V*', $row)), $this->rows);
        for ($y = $area->top; $y < $area->bottom; $y++) {
            [$start, $end] = $this->columnsInside($toLayer, $y, $area);
            if ($end > $start) {
                $background = substr($canvas->rows[$y], $start * 4, ($end - $start) * 4);
                $pixels = PackedPixels::compose($background, self::sampleRow($rows, $toLayer, $y, $start, $end));
                $canvas->rows[$y] = substr_replace($canvas->rows[$y], $pixels, $start * 4, ($end - $start) * 4);
            }
        }
    }

    /** @return array{int,int} */
    private function columnsInside(AffineTransform $toLayer, int $y, PixelBounds $area): array
    {
        $start = $area->left;
        $end = $area->right;
        [$originX, $originY] = $toLayer->apply(0.5, $y + 0.5);
        foreach ([[$originX, $toLayer->a, $this->width], [$originY, $toLayer->b, $this->height]] as [$origin, $step, $size]) {
            if (abs($step) < self::EDGE) {
                if ($origin < -1 || $origin > $size + 1) {
                    return [0, 0];
                }
                continue;
            }
            $first = (-1 - $origin) / $step;
            $second = ($size + 1 - $origin) / $step;
            $start = max($start, (int) floor(min($first, $second)));
            $end = min($end, (int) ceil(max($first, $second)) + 1);
        }

        return [$start, $end];
    }

    /** @param list<list<int>> $rows */
    private static function sampleRow(array $rows, AffineTransform $toLayer, int $y, int $start, int $end): string
    {
        [$sourceX, $sourceY] = $toLayer->apply($start + 0.5, $y + 0.5);
        $sourceX -= 0.5;
        $sourceY -= 0.5;
        $empty = [];
        $pixels = [];
        for ($x = $start; $x < $end; $x++) {
            $column = (int) floor($sourceX + self::EDGE);
            $row = (int) floor($sourceY + self::EDGE);
            $right = (int) (($sourceX - $column) * 256 + 0.5);
            $lower = (int) (($sourceY - $row) * 256 + 0.5);
            $upperRow = $rows[$row] ?? $empty;
            if ($right === 0 && $lower === 0) {
                $pixels[] = $upperRow[$column] ?? 0;
            } else {
                $lowerRow = $rows[$row + 1] ?? $empty;
                $upper = self::mix($upperRow[$column] ?? 0, $upperRow[$column + 1] ?? 0, $right);
                $pixels[] = self::mix($upper, self::mix($lowerRow[$column] ?? 0, $lowerRow[$column + 1] ?? 0, $right), $lower);
            }
            $sourceX += $toLayer->a;
            $sourceY += $toLayer->b;
        }

        return pack('V*', ...$pixels);
    }

    private static function mix(int $from, int $to, int $weight): int
    {
        if ($from === $to) {
            return $from;
        }
        $remaining = 256 - $weight;

        return ((($from & self::CHANNELS) * $remaining + ($to & self::CHANNELS) * $weight) >> 8 & self::CHANNELS)
            | (($from >> 8 & self::CHANNELS) * $remaining + ($to >> 8 & self::CHANNELS) * $weight) & ~self::CHANNELS & 0xffffffff;
    }
}
