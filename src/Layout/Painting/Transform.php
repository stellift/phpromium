<?php

declare(strict_types=1);

namespace Phpromium\Layout\Painting;

use Phpromium\Layout\Box;
use Phpromium\Layout\Fragment\BoxFragment;
use Phpromium\Layout\StyleLength;

final class Transform
{
    private const IDENTITY = [1.0, 0.0, 0.0, 1.0, 0.0, 0.0];
    private const ORIGIN_KEYWORDS = ['left' => '0%', 'top' => '0%', 'center' => '50%', 'right' => '100%', 'bottom' => '100%'];
    private const ANGLE_UNITS = ['deg' => 1.0, 'grad' => 0.9, 'turn' => 360.0, 'rad' => 180 / M_PI, '' => 1.0];

    /** @return ?array{float,float,float,float,float,float} */
    public static function of(BoxFragment $fragment): ?array
    {
        $style = $fragment->box->style;
        $source = [];
        foreach (['translate', 'rotate', 'scale'] as $property) {
            $value = $style[$property] ?? 'none';
            if ($value !== 'none') {
                $source[] = "$property(" . preg_replace('/\s+/', ',', trim($value)) . ')';
            }
        }
        $source[] = $style['transform'] ?? 'none';
        $matrix = self::IDENTITY;
        preg_match_all('/([a-z0-9]+)\(((?:[^()]|\((?:[^()]|\([^()]*\))*\))*)\)/i', implode(' ', $source), $functions, PREG_SET_ORDER);
        foreach ($functions as [, $name, $arguments]) {
            $matrix = self::multiply($matrix, self::matrixOf(strtolower($name), array_map(trim(...), explode(',', $arguments)), $fragment));
        }
        if ($matrix === self::IDENTITY) {
            return null;
        }
        [$x, $y] = self::origin($fragment);

        return self::multiply(self::multiply([1.0, 0.0, 0.0, 1.0, $x, $y], $matrix), [1.0, 0.0, 0.0, 1.0, -$x, -$y]);
    }

    /** @return array{float,float} */
    private static function origin(BoxFragment $fragment): array
    {
        $box = $fragment->box;
        $parts = preg_split('/\s+(?![^(]*\))/', trim($box->style['transform-origin'] ?? '50% 50%'));
        if (in_array($parts[0], ['top', 'bottom'], true) || in_array($parts[1] ?? '', ['left', 'right'], true)) {
            $parts = [$parts[1] ?? 'center', $parts[0]];
        }
        [$x, $y] = [$parts[0], $parts[1] ?? 'center'];

        return [
            $fragment->pageX + self::length(self::ORIGIN_KEYWORDS[$x] ?? $x, $box, $fragment->width),
            $fragment->pageY + self::length(self::ORIGIN_KEYWORDS[$y] ?? $y, $box, $fragment->height),
        ];
    }

    private static function length(string $value, Box $box, float $percentageBase): float
    {
        return StyleLength::resolve($value, $box->fontSize, $percentageBase) ?? 0.0;
    }

    /**
     * @param list<string> $arguments
     * @return array{float,float,float,float,float,float}
     */
    private static function matrixOf(string $name, array $arguments, BoxFragment $fragment): array
    {
        $box = $fragment->box;
        $first = $arguments[0];
        $second = $arguments[1] ?? null;

        return match ($name) {
            'translate', 'translate3d' => [1.0, 0.0, 0.0, 1.0, self::length($first, $box, $fragment->width), self::length($second ?? '0', $box, $fragment->height)],
            'translatex' => [1.0, 0.0, 0.0, 1.0, self::length($first, $box, $fragment->width), 0.0],
            'translatey' => [1.0, 0.0, 0.0, 1.0, 0.0, self::length($first, $box, $fragment->height)],
            'scale', 'scale3d' => [self::number($first), 0.0, 0.0, self::number($second ?? $first), 0.0, 0.0],
            'scalex' => [self::number($first), 0.0, 0.0, 1.0, 0.0, 0.0],
            'scaley' => [1.0, 0.0, 0.0, self::number($first), 0.0, 0.0],
            'rotate', 'rotatez' => self::rotation(self::angle($first)),
            'rotatex' => [1.0, 0.0, 0.0, cos(self::angle($first)), 0.0, 0.0],
            'rotatey' => [cos(self::angle($first)), 0.0, 0.0, 1.0, 0.0, 0.0],
            'skew' => [1.0, tan(self::angle($second ?? '0')), tan(self::angle($first)), 1.0, 0.0, 0.0],
            'skewx' => [1.0, 0.0, tan(self::angle($first)), 1.0, 0.0, 0.0],
            'skewy' => [1.0, tan(self::angle($first)), 0.0, 1.0, 0.0, 0.0],
            'matrix' => count($arguments) === 6 ? array_map(floatval(...), $arguments) : self::IDENTITY,
            'matrix3d' => count($arguments) === 16
                ? array_map(static fn(int $index) => (float) $arguments[$index], [0, 1, 4, 5, 12, 13])
                : self::IDENTITY,
            default => self::IDENTITY,
        };
    }

    private static function number(string $value): float
    {
        return str_ends_with($value, '%') ? (float) $value / 100 : (float) $value;
    }

    private static function angle(string $value): float
    {
        return preg_match('/^([+-]?[\d.]+(?:e[+-]?\d+)?)(deg|grad|turn|rad|)$/i', $value, $match)
            ? deg2rad((float) $match[1] * self::ANGLE_UNITS[strtolower($match[2])])
            : 0.0;
    }

    /** @return array{float,float,float,float,float,float} */
    private static function rotation(float $angle): array
    {
        return [cos($angle), sin($angle), -sin($angle), cos($angle), 0.0, 0.0];
    }

    /**
     * @param array{float,float,float,float,float,float} $left
     * @param array{float,float,float,float,float,float} $right
     * @return array{float,float,float,float,float,float}
     */
    public static function multiply(array $left, array $right): array
    {
        [$a, $b, $c, $d, $e, $f] = $left;

        return [
            $a * $right[0] + $c * $right[1],
            $b * $right[0] + $d * $right[1],
            $a * $right[2] + $c * $right[3],
            $b * $right[2] + $d * $right[3],
            $a * $right[4] + $c * $right[5] + $e,
            $b * $right[4] + $d * $right[5] + $f,
        ];
    }
}
