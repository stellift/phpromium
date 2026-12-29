<?php

declare(strict_types=1);

namespace Phpromium\Paint\Style;

use Phpromium\Css\Length;
use Phpromium\Css\Splitter;
use Phpromium\Graphics\ClipShape;
use Phpromium\Graphics\RoundedRectangle;
use Phpromium\Svg\Matrix;
use Phpromium\Svg\PathBuilder;
use Phpromium\Svg\PathParser;

final class BasicShape
{
    private const FUNCTION_CALL = '/^(inset|rect|xywh|circle|ellipse|polygon|path)\((.*)\)$/is';
    private const FILL_RULE = '/^\s*(nonzero|evenodd)\s*,/i';

    private function __construct(
        private readonly float $left,
        private readonly float $top,
        private readonly float $width,
        private readonly float $height,
        private readonly float $fontSize,
    ) {}

    /** @param array{float,float,float,float} $area left, top, width and height of the reference box */
    public static function parse(string $value, array $area, float $fontSize): ?ClipShape
    {
        if (!preg_match(self::FUNCTION_CALL, trim($value), $match)) {
            return null;
        }
        $shape = new self(...$area, fontSize: $fontSize);

        return match (strtolower($match[1])) {
            'inset' => $shape->inset($match[2]),
            'rect' => $shape->rectangle($match[2]),
            'xywh' => $shape->sizedRectangle($match[2]),
            'circle' => $shape->circle($match[2]),
            'ellipse' => $shape->ellipse($match[2]),
            'polygon' => $shape->polygon($match[2]),
            'path' => $shape->path($match[2]),
        };
    }

    private function inset(string $arguments): ?ClipShape
    {
        [$edges, $radii] = self::splitRounding($arguments);
        $edges = self::expandSides($edges);

        return $edges === null ? null : $this->insetBy(
            $this->resolve($edges[0], $this->height),
            $this->resolve($edges[1], $this->width),
            $this->resolve($edges[2], $this->height),
            $this->resolve($edges[3], $this->width),
            $radii,
        );
    }

    private function rectangle(string $arguments): ?ClipShape
    {
        [$edges, $radii] = self::splitRounding($arguments);
        if (count($edges) !== 4) {
            return null;
        }
        [$top, $right, $bottom, $left] = $edges;
        $right = $right === 'auto' ? $this->width : $this->resolve($right, $this->width);
        $bottom = $bottom === 'auto' ? $this->height : $this->resolve($bottom, $this->height);

        return $this->insetBy(
            $top === 'auto' ? 0.0 : $this->resolve($top, $this->height),
            $right === null ? null : $this->width - $right,
            $bottom === null ? null : $this->height - $bottom,
            $left === 'auto' ? 0.0 : $this->resolve($left, $this->width),
            $radii,
        );
    }

    private function sizedRectangle(string $arguments): ?ClipShape
    {
        [$edges, $radii] = self::splitRounding($arguments);
        if (count($edges) !== 4) {
            return null;
        }
        $left = $this->resolve($edges[0], $this->width);
        $top = $this->resolve($edges[1], $this->height);
        $width = $this->resolve($edges[2], $this->width);
        $height = $this->resolve($edges[3], $this->height);

        return $left === null || $top === null || $width === null || $height === null
            ? null
            : $this->insetBy($top, $this->width - $left - $width, $this->height - $top - $height, $left, $radii);
    }

    /** @return array{list<string>,string} */
    private static function splitRounding(string $arguments): array
    {
        $parts = preg_split('/\bround\b/i', $arguments, 2);

        return [Splitter::split($parts[0], ' '), $parts[1] ?? ''];
    }

    /**
     * @param list<string> $values
     * @return ?array{string,string,string,string}
     */
    private static function expandSides(array $values): ?array
    {
        return match (count($values)) {
            1 => [$values[0], $values[0], $values[0], $values[0]],
            2 => [$values[0], $values[1], $values[0], $values[1]],
            3 => [$values[0], $values[1], $values[2], $values[1]],
            4 => $values,
            default => null,
        };
    }

    private function insetBy(?float $top, ?float $right, ?float $bottom, ?float $left, string $rounding): ?ClipShape
    {
        $radii = $this->parseRadii($rounding);
        if ($top === null || $right === null || $bottom === null || $left === null || $radii === null) {
            return null;
        }
        [$left, $right] = self::shrinkToFit($left, $right, $this->width);
        [$top, $bottom] = self::shrinkToFit($top, $bottom, $this->height);

        return new ClipShape([RoundedRectangle::fitted(
            $this->left + $left,
            $this->top + $top,
            $this->left + $this->width - $right,
            $this->top + $this->height - $bottom,
            $radii,
        )->contour()]);
    }

    /** @return array{float,float} */
    private static function shrinkToFit(float $start, float $end, float $size): array
    {
        $sum = $start + $end;

        return $sum > $size && $sum > 0 ? [$start * $size / $sum, $end * $size / $sum] : [$start, $end];
    }

    /** @return ?list<array{float,float}> */
    private function parseRadii(string $rounding): ?array
    {
        if ($rounding === '') {
            return [[0.0, 0.0], [0.0, 0.0], [0.0, 0.0], [0.0, 0.0]];
        }
        $axes = Splitter::split($rounding, '/');
        $horizontal = self::expandSides(Splitter::split($axes[0], ' '));
        $vertical = isset($axes[1]) ? self::expandSides(Splitter::split($axes[1], ' ')) : $horizontal;
        if ($horizontal === null || $vertical === null) {
            return null;
        }
        $radii = [];
        foreach ($horizontal as $corner => $radius) {
            $radii[] = [max(0.0, $this->resolve($radius, $this->width) ?? 0.0), max(0.0, $this->resolve($vertical[$corner], $this->height) ?? 0.0)];
        }

        return $radii;
    }

    private function circle(string $arguments): ?ClipShape
    {
        [$sizes, $center] = $this->splitCenter($arguments);
        if ($center === null || count($sizes) > 1) {
            return null;
        }
        [$x, $y] = $center;
        $edges = [abs($x), abs($this->width - $x), abs($y), abs($this->height - $y)];
        $radius = match ($sizes[0] ?? 'closest-side') {
            'closest-side' => min($edges),
            'farthest-side' => max($edges),
            default => $this->resolve($sizes[0], hypot($this->width, $this->height) / M_SQRT2),
        };

        return $this->oval($x, $y, $radius, $radius);
    }

    private function ellipse(string $arguments): ?ClipShape
    {
        [$sizes, $center] = $this->splitCenter($arguments);
        if ($center === null || (count($sizes) !== 2 && $sizes !== [])) {
            return null;
        }
        [$x, $y] = $center;

        return $this->oval(
            $x,
            $y,
            $this->axisRadius($sizes[0] ?? 'closest-side', $x, $this->width),
            $this->axisRadius($sizes[1] ?? 'closest-side', $y, $this->height),
        );
    }

    private function axisRadius(string $size, float $center, float $length): ?float
    {
        return match ($size) {
            'closest-side' => min(abs($center), abs($length - $center)),
            'farthest-side' => max(abs($center), abs($length - $center)),
            default => $this->resolve($size, $length),
        };
    }

    /** @return array{list<string>,?array{float,float}} */
    private function splitCenter(string $arguments): array
    {
        $parts = Splitter::split(strtolower($arguments), ' ');
        $keyword = array_search('at', $parts, true);
        if ($keyword === false) {
            return [$parts, [$this->width / 2, $this->height / 2]];
        }
        $position = array_slice($parts, $keyword + 1);
        $isValid = $position !== [] && count($position) !== 3 && count($position) <= 4;

        return [
            array_slice($parts, 0, $keyword),
            $isValid ? Position::parse(implode(' ', $position))->resolve($this->width, $this->height, $this->fontSize) : null,
        ];
    }

    private function oval(float $x, float $y, ?float $radiusX, ?float $radiusY): ?ClipShape
    {
        if ($radiusX === null || $radiusY === null || $radiusX < 0 || $radiusY < 0) {
            return null;
        }
        $x += $this->left;
        $y += $this->top;

        return new ClipShape([(new RoundedRectangle($x - $radiusX, $y - $radiusY, $x + $radiusX, $y + $radiusY, array_fill(0, 4, [$radiusX, $radiusY])))->contour()]);
    }

    private function polygon(string $arguments): ?ClipShape
    {
        [$isEvenOdd, $arguments] = self::splitFillRule($arguments);
        $points = [];
        foreach (Splitter::split($arguments, ',') as $pair) {
            $coordinates = Splitter::split($pair, ' ');
            $x = $this->resolve($coordinates[0] ?? '', $this->width);
            $y = $this->resolve($coordinates[1] ?? '', $this->height);
            if ($x === null || $y === null || count($coordinates) !== 2) {
                return null;
            }
            $points[] = [$this->left + $x, $this->top + $y];
        }

        return $points === [] ? null : new ClipShape([$points], $isEvenOdd);
    }

    private function path(string $arguments): ?ClipShape
    {
        [$isEvenOdd, $arguments] = self::splitFillRule($arguments);
        $builder = new PathBuilder(Matrix::translation($this->left, $this->top));
        PathParser::build(trim($arguments, " \t\r\n\"'"), $builder);
        $contours = array_column($builder->finish(), 'points');

        return $contours === [] ? null : new ClipShape($contours, $isEvenOdd);
    }

    /** @return array{bool,string} */
    private static function splitFillRule(string $arguments): array
    {
        return preg_match(self::FILL_RULE, $arguments, $match)
            ? [strtolower($match[1]) === 'evenodd', substr($arguments, strlen($match[0]))]
            : [false, $arguments];
    }

    private function resolve(string $value, float $base): ?float
    {
        return Length::resolve($value, $this->fontSize, $base);
    }
}
