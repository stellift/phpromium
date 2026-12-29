<?php

declare(strict_types=1);

namespace Phpromium\Shell\Stage;

use Phpromium\Shell\Theme;

final class LivingGround
{
    public const STEP_TIME = 1 / 30;
    private const LONGEST_STEP = 0.1;
    private const WAVE_TIME = 1 / 15;
    private const REST_AFTER = 20.0;
    private const FOLLOWING = 0.22;
    private const WARMING = 0.14;
    private const RISING = 0.05;
    private const LEANING = 0.06;
    private const NEGLIGIBLE = 0.01;
    private const QUIET_MARGIN = 6;

    private Horizon $horizon;
    /** @var list<string> */
    private array $resting = [];
    /** @var list<string> the page as it was painted, on the resting ground */
    private array $page = [];
    /** @var array<int,string> where the page covers the ground, for each row that does */
    private array $masks = [];
    /** @var list<string> */
    private array $lines = [];
    /** @var array{int,int,int,int} */
    private array $quiet = [0, 0, 0, 0];
    private int $left = 0;
    private int $right = 0;
    private string $key = '';
    private ?Glow $glow = null;
    private float $clock = 0;
    private float $force = 0;
    private float $warmth = 0;
    private float $lean = 0;
    private float $x = 0;
    private float $y = 0;
    /** @var ?array{int,int} */
    private ?array $target = null;
    private float $lastInput;
    private float $lastStep;
    private float $lastWave;

    public function __construct(float $now)
    {
        $this->lastInput = $this->lastStep = $this->lastWave = $now;
    }

    public function follow(int $x, int $y, float $now): void
    {
        $this->wake($now);
        $this->target = [intdiv($x, Horizon::CELL), intdiv($y, Horizon::CELL)];
        if ($this->warmth <= 0) {
            [$this->x, $this->y] = $this->target;
        }
    }

    public function leave(): void
    {
        $this->target = null;
    }

    public function wake(float $now): void
    {
        if (!$this->isMoving($now)) {
            $this->lastStep = $this->lastWave = $now;
        }
        $this->lastInput = $now;
    }

    public function isMoving(float $now): bool
    {
        return $this->force > 0 || $this->warmth > 0 || $this->isAwake($now);
    }

    private function isAwake(float $now): bool
    {
        return $now - $this->lastInput < self::REST_AFTER;
    }

    public function timeUntilStep(float $now): float
    {
        return $this->isMoving($now) ? max(0.0, $this->lastStep + self::STEP_TIME - $now) : INF;
    }

    /**
     * @param list<string> $page
     * @return list<string> the page on the moving ground
     */
    public function cover(array $page, Theme $theme): array
    {
        [$width, $height] = [intdiv(strlen($page[0]), 4), count($page)];
        $key = "$theme->name:$width:$height";
        if ($key !== $this->key) {
            $this->key = $key;
            $this->horizon = Horizon::of($theme, $width, $height);
            $this->horizon->move($this->clock, $this->force, $this->lean);
            $this->resting = Sky::rows($width, $height, $theme);
            $this->page = $this->lines = [];
        }
        $known = $this->page;
        $this->page = $page;
        if ($this->lines !== []) {
            $this->findContent($known);
        } elseif ($this->force > 0 || $this->warmth > 0) {
            $this->prepare();
        } else {
            return $page;
        }

        return $this->composed(0, $height);
    }

    private function prepare(): void
    {
        $this->masks = [];
        $this->left = strlen($this->page[0]);
        $this->right = 0;
        $this->findContent([]);
        $this->glow = $this->shine();
        for ($line = 0; $line < $this->horizon->lines; $line++) {
            $this->lines[$line] = $this->horizon->row($line, $this->glow);
        }
    }

    /** @param list<string> $known rows whose content was found before */
    private function findContent(array $known): void
    {
        $changed = implode('', array_map(chr(...), range(1, 255)));
        $full = str_repeat("\xff", 255);
        foreach ($this->page as $y => $row) {
            if ($row === ($known[$y] ?? null)) {
                continue;
            }
            if ($row === $this->resting[$y]) {
                unset($this->masks[$y]);
                continue;
            }
            $mask = $this->masks[$y] = strtr($row ^ $this->resting[$y], $changed, $full);
            $this->left = min($this->left, strspn($mask, "\0"));
            $this->right = max($this->right, strlen(rtrim($mask, "\0")));
        }
        $size = Horizon::CELL * 4;
        $this->quiet = $this->masks === [] ? [0, 0, 0, 0] : [
            max(0, intdiv($this->left, $size) - self::QUIET_MARGIN),
            intdiv(min(array_keys($this->masks)), Horizon::CELL) - self::QUIET_MARGIN,
            intdiv($this->right, $size) + self::QUIET_MARGIN,
            intdiv(max(array_keys($this->masks)), Horizon::CELL) + self::QUIET_MARGIN,
        ];
    }

    private function shine(): ?Glow
    {
        return $this->warmth > 0 ? new Glow($this->x, $this->y, $this->warmth, $this->quiet) : null;
    }

    /** @return list<string> */
    private function composed(int $top, int $bottom): array
    {
        $rows = [];
        for ($y = $top; $y < $bottom; $y++) {
            $ground = $this->lines[$y >> 1];
            $rows[] = isset($this->masks[$y]) ? $ground ^ ($ground ^ $this->page[$y]) & $this->masks[$y] : $ground;
        }

        return $rows;
    }

    /** @return iterable<int,list<string>> changed rows of the page by the position of the first one */
    public function step(float $now): iterable
    {
        if ($now - $this->lastStep < self::STEP_TIME || $this->page === []) {
            return;
        }
        $this->lastStep = $now;
        $this->lines === [] && $this->prepare();
        $previous = $this->glow;
        $this->ease($now);
        $isWaving = $this->wave($now);
        $this->glow = $this->shine();
        $dirty = [];
        foreach ([$previous, $this->glow] as $glow) {
            if ($glow !== null) {
                $dirty += array_fill_keys(range($glow->firstLine(), $glow->lastLine($this->horizon->lines)), true);
            }
        }
        if ($isWaving) {
            $dirty += array_fill_keys(range($this->horizon->firstLine, $this->horizon->lines - 1), true);
        }
        ksort($dirty);
        $start = $end = -1;
        foreach ($dirty as $line => $_) {
            $row = $this->horizon->row($line, $this->glow);
            if ($row === $this->lines[$line]) {
                continue;
            }
            $this->lines[$line] = $row;
            if ($line !== $end) {
                if ($start >= 0) {
                    yield $start * Horizon::CELL => $this->changedRows($start, $end);
                }
                $start = $line;
            }
            $end = $line + 1;
        }
        if ($start >= 0) {
            yield $start * Horizon::CELL => $this->changedRows($start, $end);
        }
    }

    /** @return list<string> */
    private function changedRows(int $start, int $end): array
    {
        return $this->composed($start * Horizon::CELL, min(count($this->page), $end * Horizon::CELL));
    }

    private function ease(float $now): void
    {
        $this->warmth = self::approach($this->warmth, $this->target === null || !$this->isAwake($now) ? 0 : 1, self::WARMING);
        if ($this->target !== null) {
            $this->x += ($this->target[0] - $this->x) * self::FOLLOWING;
            $this->y += ($this->target[1] - $this->y) * self::FOLLOWING;
        }
    }

    private function wave(float $now): bool
    {
        if ($now - $this->lastWave < self::WAVE_TIME - 0.001) {
            return false;
        }
        $before = $this->force;
        $this->clock += min(self::LONGEST_STEP, $now - $this->lastWave);
        $this->lastWave = $now;
        $this->force = self::approach($this->force, $this->isAwake($now) ? 1 : 0, self::RISING);
        $middle = $this->horizon->columns / 2;
        $this->lean += (($this->target === null ? 0 : ($this->target[0] - $middle) / $middle) * $this->force - $this->lean) * self::LEANING;
        if ($this->force <= 0) {
            $this->lean = 0;
            $this->clock = 0;
        }
        $this->horizon->move($this->clock, $this->force, $this->lean);

        return $before > 0 || $this->force > 0;
    }

    private static function approach(float $value, float $goal, float $share): float
    {
        $value += ($goal - $value) * $share;

        return abs($goal - $value) < self::NEGLIGIBLE ? $goal : $value;
    }
}
