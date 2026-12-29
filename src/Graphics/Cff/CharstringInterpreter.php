<?php

declare(strict_types=1);

namespace Phpromium\Graphics\Cff;

final class CharstringInterpreter
{
    private const MAX_DEPTH = 10;
    private const CURVE_STEPS = 6;
    private const FIXED_POINT_ONE = 65536;

    /** @var list<int|float> */
    private array $stack = [];
    /** @var list<list<array{int|float,int|float,bool}>> */
    private array $contours = [];
    /** @var list<array{int|float,int|float,bool}> */
    private array $contour = [];
    private int|float $x = 0;
    private int|float $y = 0;
    private int $hintCount = 0;
    private int $regionCount;
    private bool $isFinished = false;

    /** @param list<int> $regionCounts */
    public function __construct(
        private readonly CffIndex $globalSubroutines,
        private readonly ?CffIndex $localSubroutines,
        private readonly array $regionCounts,
        private readonly bool $isVariable,
    ) {
        $this->regionCount = $regionCounts[0] ?? 0;
    }

    /** @return list<list<array{int|float,int|float,bool}>> */
    public function run(string $charstring): array
    {
        $this->execute($charstring, 0);
        $this->closeContour();

        return $this->contours;
    }

    private function execute(string $code, int $depth): void
    {
        for ($offset = 0, $length = strlen($code); $offset < $length && !$this->isFinished;) {
            $byte = ord($code[$offset++]);
            if ($byte >= 32 || $byte === 28) {
                $this->stack[] = self::readNumber($code, $offset, $byte);
                continue;
            }
            match ($byte) {
                1, 3, 18, 23 => $this->countHints(),
                19, 20 => $this->skipHintMask($offset),
                10 => $this->call($this->localSubroutines, $depth),
                29 => $this->call($this->globalSubroutines, $depth),
                11 => $offset = $length,
                12 => $this->flex(ord($code[$offset++] ?? "\0")),
                14 => $this->isFinished = true,
                15 => $this->regionCount = $this->regionCounts[(int) array_pop($this->stack)] ?? 0,
                16 => $this->discardVariations(),
                default => $this->draw($byte),
            };
        }
    }

    private static function readNumber(string $code, int &$offset, int $byte): int|float
    {
        if ($byte < 247 && $byte !== 28) {
            return $byte - 139;
        }
        $first = ord($code[$offset++] ?? "\0");
        if ($byte < 251 && $byte !== 28) {
            return ($byte - 247) * 256 + $first + 108;
        }
        if ($byte < 255 && $byte !== 28) {
            return -($byte - 251) * 256 - $first - 108;
        }
        $value = $first << 8 | ord($code[$offset++] ?? "\0");
        if ($byte === 28) {
            return $value > 0x7fff ? $value - 0x10000 : $value;
        }
        $value = $value << 16 | ord($code[$offset++] ?? "\0") << 8 | ord($code[$offset++] ?? "\0");

        return ($value > 0x7fffffff ? $value - 0x100000000 : $value) / self::FIXED_POINT_ONE;
    }

    private function countHints(): void
    {
        $this->hintCount += count($this->stack) >> 1;
        $this->stack = [];
    }

    private function skipHintMask(int &$offset): void
    {
        $this->countHints();
        $offset += $this->hintCount + 7 >> 3;
    }

    private function call(?CffIndex $subroutines, int $depth): void
    {
        $index = (int) array_pop($this->stack);
        if ($subroutines !== null && $depth < self::MAX_DEPTH) {
            $bias = match (true) {
                $subroutines->count < 1240 => 107,
                $subroutines->count < 33900 => 1131,
                default => 32768,
            };
            $this->execute($subroutines->get($index + $bias), $depth + 1);
        }
    }

    private function discardVariations(): void
    {
        $count = (int) array_pop($this->stack);
        if ($this->isVariable && $count > 0) {
            array_splice($this->stack, max(0, count($this->stack) - $count * $this->regionCount));
        }
    }

    private function draw(int $operator): void
    {
        $operands = $this->stack;
        $this->stack = [];
        match ($operator) {
            21 => $this->moveBy(...array_slice([0, 0, ...$operands], -2)),
            22 => $this->moveBy(array_last($operands) ?? 0, 0),
            4 => $this->moveBy(0, array_last($operands) ?? 0),
            5 => $this->drawLines($operands),
            6 => $this->drawAlternatingLines($operands, true),
            7 => $this->drawAlternatingLines($operands, false),
            8 => $this->drawCurves($operands),
            24 => $this->drawCurvesThenLine($operands),
            25 => $this->drawLinesThenCurve($operands),
            26 => $this->drawVerticalCurves($operands),
            27 => $this->drawHorizontalCurves($operands),
            30 => $this->drawAlternatingCurves($operands, false),
            31 => $this->drawAlternatingCurves($operands, true),
            default => null,
        };
    }

    private function closeContour(): void
    {
        if (count($this->contour) > 2) {
            $this->contours[] = $this->contour;
        }
        $this->contour = [];
    }

    private function moveBy(int|float $dx, int|float $dy): void
    {
        $this->closeContour();
        $this->x += $dx;
        $this->y += $dy;
        $this->contour[] = [$this->x, $this->y, true];
    }

    private function lineBy(int|float $dx, int|float $dy): void
    {
        $this->x += $dx;
        $this->y += $dy;
        $this->contour[] = [$this->x, $this->y, true];
    }

    private function curveBy(int|float $dx1, int|float $dy1, int|float $dx2, int|float $dy2, int|float $dx3, int|float $dy3): void
    {
        $x0 = $this->x;
        $y0 = $this->y;
        $x1 = $x0 + $dx1;
        $y1 = $y0 + $dy1;
        $x2 = $x1 + $dx2;
        $y2 = $y1 + $dy2;
        $this->x = $x2 + $dx3;
        $this->y = $y2 + $dy3;
        for ($step = 1; $step <= self::CURVE_STEPS; $step++) {
            $t = $step / self::CURVE_STEPS;
            $u = 1 - $t;
            $a = $u * $u * $u;
            $b = 3 * $u * $u * $t;
            $c = 3 * $u * $t * $t;
            $d = $t * $t * $t;
            $this->contour[] = [$a * $x0 + $b * $x1 + $c * $x2 + $d * $this->x, $a * $y0 + $b * $y1 + $c * $y2 + $d * $this->y, true];
        }
    }

    /** @param list<int|float> $operands */
    private function drawLines(array $operands): void
    {
        foreach (array_chunk($operands, 2) as $delta) {
            $this->lineBy($delta[0], $delta[1] ?? 0);
        }
    }

    /** @param list<int|float> $operands */
    private function drawAlternatingLines(array $operands, bool $isHorizontal): void
    {
        foreach ($operands as $delta) {
            $isHorizontal ? $this->lineBy($delta, 0) : $this->lineBy(0, $delta);
            $isHorizontal = !$isHorizontal;
        }
    }

    /** @param list<int|float> $operands */
    private function drawCurves(array $operands): void
    {
        foreach (array_chunk($operands, 6) as $deltas) {
            if (count($deltas) === 6) {
                $this->curveBy(...$deltas);
            }
        }
    }

    /** @param list<int|float> $operands */
    private function drawCurvesThenLine(array $operands): void
    {
        $this->drawCurves(array_slice($operands, 0, -2));
        $this->drawLines(array_slice($operands, -2));
    }

    /** @param list<int|float> $operands */
    private function drawLinesThenCurve(array $operands): void
    {
        $this->drawLines(array_slice($operands, 0, -6));
        $this->drawCurves(array_slice($operands, -6));
    }

    /** @param list<int|float> $operands */
    private function drawVerticalCurves(array $operands): void
    {
        $dx = count($operands) % 4 === 1 ? array_shift($operands) : 0;
        foreach (array_chunk($operands, 4) as $deltas) {
            if (count($deltas) === 4) {
                $this->curveBy($dx, $deltas[0], $deltas[1], $deltas[2], 0, $deltas[3]);
                $dx = 0;
            }
        }
    }

    /** @param list<int|float> $operands */
    private function drawHorizontalCurves(array $operands): void
    {
        $dy = count($operands) % 4 === 1 ? array_shift($operands) : 0;
        foreach (array_chunk($operands, 4) as $deltas) {
            if (count($deltas) === 4) {
                $this->curveBy($deltas[0], $dy, $deltas[1], $deltas[2], $deltas[3], 0);
                $dy = 0;
            }
        }
    }

    /** @param list<int|float> $operands */
    private function drawAlternatingCurves(array $operands, bool $isHorizontal): void
    {
        $curves = intdiv(count($operands), 4);
        $last = count($operands) % 4 === 1 ? array_pop($operands) : 0;
        for ($curve = 0; $curve < $curves; $curve++) {
            [$first, $dx, $dy, $final] = array_slice($operands, $curve * 4, 4);
            $extra = $curve === $curves - 1 ? $last : 0;
            $isHorizontal ? $this->curveBy($first, 0, $dx, $dy, $extra, $final) : $this->curveBy(0, $first, $dx, $dy, $final, $extra);
            $isHorizontal = !$isHorizontal;
        }
    }

    private function flex(int $operator): void
    {
        $operands = array_pad($this->stack, 13, 0);
        $this->stack = [];
        if ($operator === 35) {
            $this->curveBy(...array_slice($operands, 0, 6));
            $this->curveBy(...array_slice($operands, 6, 6));
        } elseif ($operator === 34) {
            [$dx1, $dx2, $dy2, $dx3, $dx4, $dx5, $dx6] = $operands;
            $this->curveBy($dx1, 0, $dx2, $dy2, $dx3, 0);
            $this->curveBy($dx4, 0, $dx5, -$dy2, $dx6, 0);
        } elseif ($operator === 36) {
            [$dx1, $dy1, $dx2, $dy2, $dx3, $dx4, $dx5, $dy5, $dx6] = $operands;
            $this->curveBy($dx1, $dy1, $dx2, $dy2, $dx3, 0);
            $this->curveBy($dx4, 0, $dx5, $dy5, $dx6, -($dy1 + $dy2 + $dy5));
        } elseif ($operator === 37) {
            [$dx1, $dy1, $dx2, $dy2, $dx3, $dy3, $dx4, $dy4, $dx5, $dy5, $last] = $operands;
            $sumX = $dx1 + $dx2 + $dx3 + $dx4 + $dx5;
            $sumY = $dy1 + $dy2 + $dy3 + $dy4 + $dy5;
            $isWide = abs($sumX) > abs($sumY);
            $this->curveBy($dx1, $dy1, $dx2, $dy2, $dx3, $dy3);
            $this->curveBy($dx4, $dy4, $dx5, $dy5, $isWide ? $last : -$sumX, $isWide ? -$sumY : $last);
        }
    }
}
