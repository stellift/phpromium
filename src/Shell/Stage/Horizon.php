<?php

declare(strict_types=1);

namespace Phpromium\Shell\Stage;

use Phpromium\Shell\Dither\Bayer;
use Phpromium\Shell\Theme;

final class Horizon
{
    public const CELL = 2;
    private const RINGS = 72;
    private const HEIGHT = 0.82;
    private const CURVE = 1.15;
    private const MIN_SPAN = 1000;
    private const AIR = 0.25;
    private const DEPTH = 0.3;
    private const SPARK_DEPTH = 0.13;
    private const MARGIN = 0.03;
    private const BREATH = 0.012;
    private const LEAN = 0.07;
    private const RIPPLE = 7;
    private const RIPPLE_DENSITY = 34;

    public readonly int $columns;
    public readonly int $lines;
    public readonly int $firstLine;
    private readonly float $radius;
    private readonly string $flat;
    private readonly string $haze;
    private readonly string $spark;
    private float $x;
    private float $y;
    /** @var list<array{float,int}> distance to the centre and level, from the outside to the inside */
    private array $rings;
    /** @var array<int,list<array{int,int}>> */
    private array $pieces = [];
    /** @var array<int,array<int,string>> */
    private array $tones = [];

    /**
     * @param array{int,int,int,float} $ground
     * @param array{int,int,int,float} $haze
     * @param array{int,int,int,float} $spark
     */
    public function __construct(private readonly int $width, private readonly int $height, array $ground, array $haze, array $spark)
    {
        $this->columns = intdiv($width + self::CELL - 1, self::CELL);
        $this->lines = intdiv($height + self::CELL - 1, self::CELL);
        $this->firstLine = (int) ($height * (self::HEIGHT - self::AIR - self::MARGIN) / self::CELL);
        $this->radius = max($width, self::MIN_SPAN) * self::CURVE;
        $this->flat = Theme::pixels($ground, $width);
        $this->haze = Theme::pixels($haze, $width);
        $this->spark = Theme::pixels($spark, $width);
        $this->move(0, 0, 0);
    }

    public static function of(Theme $theme, int $width, int $height): self
    {
        return new self($width, $height, $theme->ground, $theme->haze, $theme->spark);
    }

    public function move(float $clock, float $force, float $lean): void
    {
        $this->x = $this->width / 2 + $lean * self::LEAN * $this->width;
        $this->y = $this->height * (self::HEIGHT + $force * self::BREATH * sin($clock * 0.7)) + $this->radius;
        $this->pieces = [];
        $this->rings = [];
        $level = 0;
        for ($index = 0; $index < self::RINGS; $index++) {
            $rise = self::AIR - (self::AIR + self::DEPTH) * $index / self::RINGS;
            $value = $rise > 0
                ? 0.34 * (1 - $rise / self::AIR) ** 2.2
                : 0.95 + 2.2 * $rise + 0.42 * max(0.0, 1 + $rise / self::SPARK_DEPTH) ** 2;
            $ripple = $force * self::RIPPLE * sin($rise * self::RIPPLE_DENSITY + $clock * 1.6) * min(1.0, 3 * $value);
            $next = max(0, (int) round(Bayer::LEVELS * $value + $ripple));
            if ($next !== $level) {
                $level = $next;
                $this->rings[] = [($this->radius + $rise * $this->height) / self::CELL, $level];
            }
        }
    }

    /**
     * @param list<array{float,int}> $rings
     * @return list<array{int,int}> first column and level of each piece, from the left to the right
     */
    public static function cut(array $rings, float $x, float $distance, int $columns): array
    {
        $pieces = [[0, 0]];
        $ends = [];
        $previous = 0;
        foreach ($rings as [$radius, $level]) {
            $reach = $radius * $radius - $distance * $distance;
            if ($reach <= 0) {
                break;
            }
            $half = sqrt($reach);
            $start = (int) ($x - $half + 0.5);
            $end = (int) ($x + $half + 0.5);
            if ($end < $columns) {
                $ends[] = [max(0, $end), $previous];
            }
            if ($start > 0) {
                $pieces[] = [$start, $level];
            } else {
                $pieces = [[0, $level]];
            }
            $previous = $level;
        }
        for ($index = count($ends) - 1; $index >= 0; $index--) {
            $pieces[] = $ends[$index];
        }

        return $pieces;
    }

    /** @return list<array{int,int}> */
    private function piecesAt(int $line): array
    {
        return $line < $this->firstLine ? [[0, 0]] : $this->pieces[$line] ??= self::cut($this->rings, $this->x / self::CELL, $line - $this->y / self::CELL, $this->columns);
    }

    private function tone(int $level, int $line): string
    {
        $line &= Bayer::SIZE - 1;
        if (isset($this->tones[$level][$line])) {
            return $this->tones[$level][$line];
        }
        $y = $line * self::CELL;
        [$from, $to, $share] = $level <= Bayer::LEVELS ? [$this->flat, $this->haze, $level] : [$this->haze, $this->spark, min(Bayer::LEVELS - 1, $level - Bayer::LEVELS)];

        return $this->tones[$level][$line] = Bayer::mix($from, $to, Bayer::mask($share, $y, $this->width, self::CELL));
    }

    public function row(int $line, ?Glow $glow = null): string
    {
        $pieces = $this->piecesAt($line);
        if ($glow !== null) {
            $pieces = $glow->over($pieces, $line, $this->columns);
        }
        $row = '';
        $size = self::CELL * 4;
        [$start, $level] = $pieces[0];
        $count = count($pieces);
        for ($index = 1; $index < $count; $index++) {
            [$next, $nextLevel] = $pieces[$index];
            if ($nextLevel !== $level) {
                if ($next > $start) {
                    $row .= substr($this->tones[$level][$line & 7] ?? $this->tone($level, $line), $start * $size, ($next - $start) * $size);
                    $start = $next;
                }
                $level = $nextLevel;
            }
        }

        return $row . substr($this->tone($level, $line), $start * $size);
    }

    /** @return list<string> */
    public function rows(): array
    {
        $rows = [];
        for ($line = 0; $line < $this->lines; $line++) {
            $rows[] = $rows[] = $this->row($line);
        }

        return array_slice($rows, 0, $this->height);
    }
}
