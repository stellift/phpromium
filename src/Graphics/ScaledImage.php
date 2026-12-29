<?php

declare(strict_types=1);

namespace Phpromium\Graphics;

final class ScaledImage implements PixelSource
{
    private const HALF_PIXEL = 0.5;

    private readonly int $horizontalHalvings;
    private readonly int $verticalHalvings;
    private readonly int $sampledWidth;
    private readonly int $sampledHeight;
    /** @var array<int,string> */
    private array $rows = [];
    /** @var array<int,string> */
    private array $sampledRows = [];
    private ?string $lastSource = null;
    private string $lastSampled = '';
    /** @var ?list<array{int,int}> */
    private ?array $columns = null;

    /** @param array{w:int,h:int,rows:list<string>,alpha:bool} $image */
    public function __construct(private readonly array $image, private readonly int $width, private readonly int $height)
    {
        $this->horizontalHalvings = self::halvings($image['w'], $width);
        $this->verticalHalvings = self::halvings($image['h'], $height);
        $this->sampledWidth = max(1, $image['w'] >> $this->horizontalHalvings);
        $this->sampledHeight = max(1, $image['h'] >> $this->verticalHalvings);
    }

    private static function halvings(int $source, int $target): int
    {
        $count = 0;
        while (($source >> $count + 1) >= $target) {
            $count++;
        }

        return $count;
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
        return !$this->image['alpha'];
    }

    public function row(int $y): string
    {
        return $this->rows[$y] ??= $this->scaleRow($y);
    }

    private function scaleRow(int $y): string
    {
        [$first, $weight] = self::position($y, $this->height, $this->sampledHeight);
        $row = $this->sampledRow($first);
        if ($weight > 0) {
            $row = PackedPixels::blendRows($row, $this->sampledRow($first + 1), $weight);
        }

        return $this->sampledWidth === $this->width ? $row : $this->resampleColumns($row);
    }

    /** @return array{int,int} */
    private static function position(int $target, int $targetSize, int $sourceSize): array
    {
        $position = max(0.0, min($sourceSize - 1, ($target + self::HALF_PIXEL) * $sourceSize / $targetSize - self::HALF_PIXEL));
        $first = (int) $position;

        return [$first, (int) round(($position - $first) * PackedPixels::FULL_WEIGHT)];
    }

    private function sampledRow(int $y): string
    {
        if (!isset($this->sampledRows[$y])) {
            unset($this->sampledRows[$y - 2]);
            $source = $this->averagedSourceRow($y << $this->verticalHalvings, $this->verticalHalvings);
            if ($source === $this->lastSource) {
                return $this->sampledRows[$y] = $this->lastSampled;
            }
            $this->lastSource = $source;
            $row = $this->image['alpha'] ? PackedPixels::premultiply($source) : PackedPixels::swapRedAndBlue($source);
            for ($step = 0; $step < $this->horizontalHalvings; $step++) {
                $row = PackedPixels::halveRow($row);
            }
            $this->sampledRows[$y] = $this->lastSampled = substr($row, 0, $this->sampledWidth * 4);
        }

        return $this->sampledRows[$y];
    }

    private function averagedSourceRow(int $y, int $halvings): string
    {
        if ($halvings === 0) {
            return substr($this->image['rows'][min($y, $this->image['h'] - 1)], 0, $this->image['w'] * 4);
        }

        return PackedPixels::averageRows(
            $this->averagedSourceRow($y, $halvings - 1),
            $this->averagedSourceRow($y + (1 << $halvings - 1), $halvings - 1),
        );
    }

    private function resampleColumns(string $row): string
    {
        $this->columns ??= array_map(fn(int $x) => self::position($x, $this->width, $this->sampledWidth), range(0, $this->width - 1));
        $source = array_values(unpack('V*', $row));
        $pixels = [];
        foreach ($this->columns as [$first, $weight]) {
            $left = $source[$first];
            if ($weight === 0) {
                $pixels[] = $left;
                continue;
            }
            $right = $source[$first + 1];
            $remaining = PackedPixels::FULL_WEIGHT - $weight;
            $pixels[] = (($left & 0xff00ff) * $remaining + ($right & 0xff00ff) * $weight >> 7) & 0xff00ff
                | ((($left >> 8 & 0xff00ff) * $remaining + ($right >> 8 & 0xff00ff) * $weight >> 7) & 0xff00ff) << 8;
        }

        return pack('V*', ...$pixels);
    }
}
