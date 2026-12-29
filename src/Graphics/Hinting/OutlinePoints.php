<?php

declare(strict_types=1);

namespace Phpromium\Graphics\Hinting;

final class OutlinePoints
{
    private const NEAR_DISTANCE = 20 / 2048;

    /** @var list<int> */
    public array $xs = [];
    /** @var list<int> */
    public array $ys = [];
    /** @var list<bool> */
    public array $isOnCurve = [];
    /** @var list<int> */
    public array $next = [];
    /** @var list<int> */
    public array $previous = [];
    /** @var list<int> */
    public array $firsts = [];
    /** @var array<int,int> */
    public array $incoming = [];
    /** @var array<int,int> */
    public array $outgoing = [];
    /** @var array<int,bool> */
    public array $isWeak = [];
    public readonly bool $isReversed;
    /** @var array<int,int> */
    private array $nextDistant = [];
    /** @var array<int,int> */
    private array $previousDistant = [];

    /** @param list<list<array{int|float,int|float,bool}>> $contours */
    public function __construct(array $contours, int $unitsPerEm)
    {
        foreach ($contours as $contour) {
            $first = count($this->xs);
            $size = count($contour);
            if ($size < 2) {
                continue;
            }
            $this->firsts[] = $first;
            foreach ($contour as $index => [$x, $y, $isOnCurve]) {
                $this->xs[] = (int) round($x);
                $this->ys[] = (int) round($y);
                $this->isOnCurve[] = $isOnCurve;
                $this->next[] = $first + ($index + 1) % $size;
                $this->previous[] = $first + ($index + $size - 1) % $size;
            }
        }
        $this->isReversed = $this->doubledArea() > 0;
        $this->outgoing = $this->incoming = array_fill(0, count($this->xs), Direction::NONE);
        $this->isWeak = array_fill(0, count($this->xs), false);
        $near = (int) ($unitsPerEm * self::NEAR_DISTANCE);
        foreach ($this->firsts as $first) {
            $this->findDirections($first, $near);
        }
        $this->markWeakPoints();
    }

    private function doubledArea(): int
    {
        $area = 0;
        foreach ($this->next as $point => $next) {
            $area += ($this->ys[$next] - $this->ys[$point]) * ($this->xs[$next] + $this->xs[$point]);
        }

        return $area;
    }

    private function findDirections(int $first, int $near): void
    {
        $point = $first;
        for ($previous = $this->previous[$first]; $previous !== $first; $previous = $this->previous[$previous]) {
            if (abs($this->xs[$point] - $this->xs[$previous]) + abs($this->ys[$point] - $this->ys[$previous]) >= 2 * $near - 1) {
                break;
            }
            $point = $previous;
        }
        $first = $current = $next = $point;
        $dx = $dy = 0;
        do {
            $point = $next;
            $next = $this->next[$point];
            $dx += $this->xs[$next] - $this->xs[$point];
            $dy += $this->ys[$next] - $this->ys[$point];
            if (abs($dx) + abs($dy) < $near) {
                $this->isWeak[$next] = true;
                continue;
            }
            $direction = Direction::of($dx, $dy);
            $this->nextDistant[$current] = $next;
            $this->previousDistant[$next] = $current;
            $this->outgoing[$current] = $direction;
            for ($current = $this->next[$current]; $current !== $next; $current = $this->next[$current]) {
                $this->incoming[$current] = $this->outgoing[$current] = $direction;
                $this->nextDistant[$current] = $next;
            }
            $this->incoming[$next] = $direction;
            $dx = $dy = 0;
        } while ($next !== $first);
    }

    private function markWeakPoints(): void
    {
        foreach ($this->isOnCurve as $point => $isOnCurve) {
            if ($this->isWeak[$point]) {
                continue;
            }
            $in = $this->incoming[$point];
            $out = $this->outgoing[$point];
            $this->isWeak[$point] = !$isOnCurve || $in === -$out || ($in === $out && ($in !== Direction::NONE || $this->isFlatCorner($point)));
        }
    }

    private function isFlatCorner(int $point): bool
    {
        $before = $this->previousDistant[$point] ?? $this->previous[$point];
        $after = $this->nextDistant[$point] ?? $this->next[$point];
        $inX = $this->xs[$point] - $this->xs[$before];
        $inY = $this->ys[$point] - $this->ys[$before];
        $outX = $this->xs[$after] - $this->xs[$point];
        $outY = $this->ys[$after] - $this->ys[$point];
        $direct = self::length($inX + $outX, $inY + $outY);
        if (self::length($inX, $inY) + self::length($outX, $outY) - $direct >= $direct >> 4) {
            return false;
        }
        $this->nextDistant[$before] = $after;
        $this->previousDistant[$after] = $before;

        return true;
    }

    private static function length(int $x, int $y): int
    {
        $x = abs($x);
        $y = abs($y);

        return $x > $y ? $x + (3 * $y >> 3) : $y + (3 * $x >> 3);
    }
}
