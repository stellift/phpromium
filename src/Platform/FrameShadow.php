<?php

declare(strict_types=1);

namespace Phpromium\Platform;

final class FrameShadow
{
    public const RADIUS = 12;
    private const REACH = 26;
    private const SIZE = 2 * self::REACH + 1;
    private const COLOR = [4, 9, 26];
    private const LAYERS = [['blur' => 11.0, 'drop' => 8, 'share' => 0.8], ['blur' => 2.5, 'drop' => 1, 'share' => 0.35]];
    private const LOGISTIC_SLOPE = 1.702;
    private const SAMPLES = 4;

    /** @var array<int,list<int>> pixels with their alpha channel, for a window just large enough to hold all corners */
    private array $pixels = [];
    /** @var array<int,array<int,float>> */
    private static array $corners = [];

    public function __construct(private readonly FrameLook $look, private readonly FrameMargins $margins)
    {
        $columns = $rows = [];
        foreach (self::LAYERS as $layer) {
            $columns[] = self::profile($margins->left, $margins->right, $layer['blur'], 0);
            $rows[] = self::profile($margins->top, $margins->bottom, $layer['blur'], $layer['drop']);
        }
        for ($y = -$margins->top; $y < self::SIZE + $margins->bottom; $y++) {
            $this->pixels[$y] = $this->row($y, $columns, $rows);
        }
    }

    /** @return array<int,float> how much of the blurred window covers each position */
    private static function profile(int $before, int $after, float $blur, int $drop): array
    {
        $profile = [];
        for ($position = -$before; $position < self::SIZE + $after; $position++) {
            $centre = $position + 0.5 - $drop;
            $profile[$position] = self::rise($centre / $blur) * self::rise((self::SIZE - $centre) / $blur);
        }

        return $profile;
    }

    private static function rise(float $distance): float
    {
        return 1 / (1 + exp(-self::LOGISTIC_SLOPE * $distance));
    }

    /**
     * @param list<array<int,float>> $columns
     * @param list<array<int,float>> $rows
     * @return list<int>
     */
    private function row(int $y, array $columns, array $rows): array
    {
        $pixels = [];
        for ($x = -$this->margins->left; $x < self::SIZE + $this->margins->right; $x++) {
            $light = 1.0;
            foreach (self::LAYERS as $index => $layer) {
                $light *= 1 - $layer['share'] * $this->look->shadow * $columns[$index][$x] * $rows[$index][$y];
            }
            $pixels[] = $this->pixel(1 - $light, $this->look->line[3] * self::lineCoverage($x, $y));
        }

        return $pixels;
    }

    private static function lineCoverage(int $x, int $y): float
    {
        $across = min($x + 1, self::SIZE - $x);
        $down = min($y + 1, self::SIZE - $y);

        return match (true) {
            $across < 0 || $down < 0 => 0.0,
            $across > self::RADIUS || $down > self::RADIUS => 1.0,
            default => self::cornerCoverage(self::RADIUS + 1)[$down][$across],
        };
    }

    /** @return array<int,array<int,float>> how much of each pixel lies inside a rounded corner, by row and column */
    public static function cornerCoverage(int $radius): array
    {
        if (isset(self::$corners[$radius])) {
            return self::$corners[$radius];
        }
        $coverage = [];
        for ($index = 0; $index < $radius * $radius; $index++) {
            $inside = 0;
            for ($sample = 0; $sample < self::SAMPLES ** 2; $sample++) {
                $x = $radius - $index % $radius - ($sample % self::SAMPLES + 0.5) / self::SAMPLES;
                $y = $radius - intdiv($index, $radius) - (intdiv($sample, self::SAMPLES) + 0.5) / self::SAMPLES;
                $inside += $x * $x + $y * $y <= $radius * $radius ? 1 : 0;
            }
            $coverage[intdiv($index, $radius)][$index % $radius] = (float) $inside / self::SAMPLES ** 2;
        }

        return self::$corners[$radius] = $coverage;
    }

    private function pixel(float $shadow, float $line): int
    {
        $alpha = $line + $shadow * (1 - $line);
        $pixel = (int) round($alpha * 255);
        foreach (self::COLOR as $channel => $value) {
            $pixel = $pixel << 8 | (int) round($this->look->line[$channel] * $line + $value * $shadow * (1 - $line));
        }

        return $pixel;
    }

    /** @return list<string> the rows above a window of the given width, from one side of the shadow to the other */
    public function above(int $width): array
    {
        return $this->ends(-$this->margins->top, 0, $width);
    }

    /** @return list<string> */
    public function below(int $width): array
    {
        return $this->ends(self::SIZE, self::SIZE + $this->margins->bottom, $width);
    }

    /** @return list<string> */
    private function ends(int $from, int $to, int $width): array
    {
        $rows = [];
        for ($y = $from; $y < $to; $y++) {
            $pixels = pack('V*', ...$this->pixels[$y]);
            $middle = ($this->margins->left + self::REACH) * 4;
            $rows[] = substr($pixels, 0, $middle) . str_repeat(substr($pixels, $middle, 4), $width - self::SIZE + 1) . substr($pixels, $middle + 4);
        }

        return $rows;
    }

    /** @return list<string> the rows left of a window of the given height */
    public function before(int $height): array
    {
        return $this->sides(0, $this->margins->left, $height);
    }

    /** @return list<string> */
    public function after(int $height): array
    {
        return $this->sides($this->margins->left + self::SIZE, $this->margins->right, $height);
    }

    /** @return list<string> */
    private function sides(int $offset, int $width, int $height): array
    {
        $row = fn(int $y) => pack('V*', ...array_slice($this->pixels[$y], $offset, $width));

        return [
            ...array_map($row, range(0, self::REACH - 1)),
            ...array_fill(0, $height - self::SIZE + 1, $row(self::REACH)),
            ...array_map($row, range(self::REACH + 1, self::SIZE - 1)),
        ];
    }

    /** @return int the pixel behind a corner, counted from the nearest corner of the window */
    public function behind(int $across, int $down, bool $isRight, bool $isBottom): int
    {
        return $this->pixels[$isBottom ? self::SIZE - 1 - $down : $down][$this->margins->left + ($isRight ? self::SIZE - 1 - $across : $across)];
    }
}
