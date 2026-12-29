<?php

declare(strict_types=1);

namespace Phpromium\Svg;

final class TransformParser
{
    private const FUNCTION = '/([a-zA-Z]+)\s*\(([^)]*)\)/';
    private const DEGREES_PER_UNIT = ['grad' => 0.9, 'turn' => 360.0, 'rad' => 180 / M_PI];

    public static function parse(string $source): Matrix
    {
        $result = new Matrix();
        if (trim($source) === '' || trim($source) === 'none') {
            return $result;
        }
        preg_match_all(self::FUNCTION, $source, $matches, PREG_SET_ORDER);
        foreach ($matches as [, $name, $arguments]) {
            $result = $result->multiply(self::toMatrix(strtolower($name), Numbers::parseList($arguments), $arguments));
        }

        return $result;
    }

    /** @param list<float> $values */
    private static function toMatrix(string $name, array $values, string $source): Matrix
    {
        $first = $values[0] ?? 0.0;

        return match ($name) {
            'matrix' => count($values) === 6 ? new Matrix(...$values) : new Matrix(),
            'translate' => Matrix::translation($first, $values[1] ?? 0.0),
            'translatex' => Matrix::translation($first, 0),
            'translatey' => Matrix::translation(0, $first),
            'scale' => Matrix::scaling($values[0] ?? 1.0, $values[1] ?? $values[0] ?? 1.0),
            'scalex' => Matrix::scaling($values[0] ?? 1.0, 1),
            'scaley' => Matrix::scaling(1, $values[0] ?? 1.0),
            'rotate' => self::rotation(self::toDegrees($first, $source), $values[1] ?? 0.0, $values[2] ?? 0.0),
            'skewx' => new Matrix(1, 0, tan(deg2rad(self::toDegrees($first, $source))), 1),
            'skewy' => new Matrix(1, tan(deg2rad(self::toDegrees($first, $source))), 0, 1),
            default => new Matrix(),
        };
    }

    private static function toDegrees(float $value, string $source): float
    {
        foreach (self::DEGREES_PER_UNIT as $unit => $degrees) {
            if (str_contains($source, $unit)) {
                return $value * $degrees;
            }
        }

        return $value;
    }

    private static function rotation(float $degrees, float $centerX, float $centerY): Matrix
    {
        return Matrix::translation($centerX, $centerY)
            ->multiply(Matrix::rotation($degrees))
            ->multiply(Matrix::translation(-$centerX, -$centerY));
    }
}
