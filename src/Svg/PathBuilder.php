<?php

declare(strict_types=1);

namespace Phpromium\Svg;

final class PathBuilder
{
    private const TOLERANCE = 0.04;
    private const MAX_CURVE_STEPS = 64;
    private const CIRCLE_CONTROL = 0.5522847498;

    /** @var list<Subpath> */
    private array $subpaths = [];
    private ?Subpath $current = null;
    /** @var array{float,float} */
    private array $start = [0.0, 0.0];
    /** @var array{float,float} */
    private array $position = [0.0, 0.0];

    public function __construct(private readonly Matrix $matrix) {}

    /** @return list<Subpath> */
    public function finish(): array
    {
        return $this->subpaths;
    }

    public function moveTo(float $x, float $y): void
    {
        $this->start = $this->position = [$x, $y];
        $this->current = null;
    }

    public function lineTo(float $x, float $y): void
    {
        $this->open()->points[] = $this->matrix->apply($x, $y);
        $this->position = [$x, $y];
    }

    public function quadraticTo(float $controlX, float $controlY, float $x, float $y): void
    {
        [$startX, $startY] = $this->position;
        $this->cubicTo(
            $startX + 2 / 3 * ($controlX - $startX),
            $startY + 2 / 3 * ($controlY - $startY),
            $x + 2 / 3 * ($controlX - $x),
            $y + 2 / 3 * ($controlY - $y),
            $x,
            $y,
        );
    }

    public function cubicTo(float $x1, float $y1, float $x2, float $y2, float $x, float $y): void
    {
        $subpath = $this->open();
        [$startX, $startY] = $this->matrix->apply(...$this->position);
        [$firstX, $firstY] = $this->matrix->apply($x1, $y1);
        [$secondX, $secondY] = $this->matrix->apply($x2, $y2);
        [$endX, $endY] = $this->matrix->apply($x, $y);
        $deviation = max(
            hypot($startX - 2 * $firstX + $secondX, $startY - 2 * $firstY + $secondY),
            hypot($firstX - 2 * $secondX + $endX, $firstY - 2 * $secondY + $endY),
        );
        $steps = self::steps(sqrt(0.75 * $deviation / self::TOLERANCE));
        for ($step = 1; $step < $steps; $step++) {
            $t = $step / $steps;
            $u = 1 - $t;
            $startWeight = $u * $u * $u;
            $firstWeight = 3 * $u * $u * $t;
            $secondWeight = 3 * $u * $t * $t;
            $endWeight = $t * $t * $t;
            $subpath->points[] = [
                $startWeight * $startX + $firstWeight * $firstX + $secondWeight * $secondX + $endWeight * $endX,
                $startWeight * $startY + $firstWeight * $firstY + $secondWeight * $secondY + $endWeight * $endY,
            ];
        }
        $subpath->points[] = [$endX, $endY];
        $this->position = [$x, $y];
    }

    public function arcTo(float $radiusX, float $radiusY, float $rotation, bool $isLarge, bool $isSweep, float $x, float $y): void
    {
        [$startX, $startY] = $this->position;
        $radiusX = abs($radiusX);
        $radiusY = abs($radiusY);
        if ($radiusX < 1e-9 || $radiusY < 1e-9) {
            $this->lineTo($x, $y);

            return;
        }
        if ($startX === $x && $startY === $y) {
            return;
        }
        $cosine = cos(deg2rad($rotation));
        $sine = sin(deg2rad($rotation));
        $halfX = ($startX - $x) / 2;
        $halfY = ($startY - $y) / 2;
        $localX = $cosine * $halfX + $sine * $halfY;
        $localY = $cosine * $halfY - $sine * $halfX;
        $excess = ($localX / $radiusX) ** 2 + ($localY / $radiusY) ** 2;
        if ($excess > 1) {
            $radiusX *= sqrt($excess);
            $radiusY *= sqrt($excess);
            $excess = 1.0;
        }
        $factor = sqrt(max(0, (1 - $excess) / $excess)) * ($isLarge === $isSweep ? -1 : 1);
        $centerX = $factor * $radiusX * $localY / $radiusY;
        $centerY = -$factor * $radiusY * $localX / $radiusX;
        $startAngle = atan2(($localY - $centerY) / $radiusY, ($localX - $centerX) / $radiusX);
        $sweep = atan2((-$localY - $centerY) / $radiusY, (-$localX - $centerX) / $radiusX) - $startAngle;
        if ($isSweep && $sweep < 0) {
            $sweep += 2 * M_PI;
        } elseif (!$isSweep && $sweep > 0) {
            $sweep -= 2 * M_PI;
        }
        $ellipse = new Matrix(
            $cosine * $radiusX,
            $sine * $radiusX,
            -$sine * $radiusY,
            $cosine * $radiusY,
            $cosine * $centerX - $sine * $centerY + ($startX + $x) / 2,
            $sine * $centerX + $cosine * $centerY + ($startY + $y) / 2,
        );
        $this->addArc($ellipse, $startAngle, $sweep, max($radiusX, $radiusY));
        $this->lineTo($x, $y);
    }

    private function addArc(Matrix $ellipse, float $startAngle, float $sweep, float $radius): void
    {
        $subpath = $this->open();
        $toCanvas = $this->matrix->multiply($ellipse);
        $canvasRadius = max(self::TOLERANCE, $radius * $this->matrix->meanScale());
        $steps = self::steps(abs($sweep) / (2 * acos(1 - min(1, self::TOLERANCE / $canvasRadius))));
        for ($step = 1; $step < $steps; $step++) {
            $angle = $startAngle + $sweep * $step / $steps;
            $subpath->points[] = $toCanvas->apply(cos($angle), sin($angle));
        }
    }

    public function addEllipse(float $centerX, float $centerY, float $radiusX, float $radiusY): void
    {
        $this->addRoundedRectangle($centerX - $radiusX, $centerY - $radiusY, 2 * $radiusX, 2 * $radiusY, $radiusX, $radiusY);
    }

    public function addRoundedRectangle(float $x, float $y, float $width, float $height, float $radiusX, float $radiusY): void
    {
        $right = $x + $width;
        $bottom = $y + $height;
        $this->moveTo($x + $radiusX, $y);
        $this->lineTo($right - $radiusX, $y);
        if ($radiusX > 0 && $radiusY > 0) {
            $insetX = $radiusX * (1 - self::CIRCLE_CONTROL);
            $insetY = $radiusY * (1 - self::CIRCLE_CONTROL);
            $this->cubicTo($right - $insetX, $y, $right, $y + $insetY, $right, $y + $radiusY);
            $this->lineTo($right, $bottom - $radiusY);
            $this->cubicTo($right, $bottom - $insetY, $right - $insetX, $bottom, $right - $radiusX, $bottom);
            $this->lineTo($x + $radiusX, $bottom);
            $this->cubicTo($x + $insetX, $bottom, $x, $bottom - $insetY, $x, $bottom - $radiusY);
            $this->lineTo($x, $y + $radiusY);
            $this->cubicTo($x, $y + $insetY, $x + $insetX, $y, $x + $radiusX, $y);
        } else {
            $this->lineTo($right, $bottom);
            $this->lineTo($x, $bottom);
        }
        $this->close();
    }

    public function close(): void
    {
        if ($this->current !== null) {
            $this->current->isClosed = true;
            $this->current = null;
        }
        $this->position = $this->start;
    }

    private function open(): Subpath
    {
        if ($this->current === null) {
            $this->start = $this->position;
            $this->subpaths[] = $this->current = new Subpath([$this->matrix->apply(...$this->position)]);
        }

        return $this->current;
    }

    private static function steps(float $steps): int
    {
        return (int) max(1, min(self::MAX_CURVE_STEPS, ceil($steps)));
    }
}
