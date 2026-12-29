<?php

declare(strict_types=1);

namespace Phpromium\Paint\Filter;

use Phpromium\Css\Length;
use Phpromium\Css\Splitter;
use Phpromium\Paint\Style\Angle;
use Phpromium\Paint\Style\Shadow;

final class FilterParser
{
    private const FUNCTION_CALL = '/^([a-z-]+)\((.*)\)$/is';

    /** @return list<LayerFilter> */
    public static function parse(string $value, float $fontSize, string $currentColor): array
    {
        if ($value === 'none' || $value === '') {
            return [];
        }
        $filters = [];
        foreach (Splitter::split($value, ' ') as $source) {
            if (preg_match(self::FUNCTION_CALL, $source, $match)) {
                $filters[] = self::create(strtolower($match[1]), trim($match[2]), $fontSize, $currentColor);
            }
        }

        return array_values(array_filter($filters));
    }

    private static function create(string $name, string $argument, float $fontSize, string $currentColor): ?LayerFilter
    {
        if ($name === 'blur') {
            $deviation = Length::resolve($argument, $fontSize, null);

            return $deviation > 0 ? new BlurFilter($deviation) : null;
        }
        if ($name === 'drop-shadow') {
            $shadow = Shadow::parseList($argument, $fontSize, $currentColor)[0] ?? null;

            return $shadow === null ? null : new DropShadowFilter($shadow);
        }
        if ($name === 'hue-rotate') {
            $angle = Angle::parse($argument);

            return $angle === null ? null : ColorFilter::hueRotation($angle);
        }
        $amount = self::amount($argument);

        return $amount === null ? null : self::adjustment($name, $amount);
    }

    private static function adjustment(string $name, float $amount): ?LayerFilter
    {
        $portion = min(1.0, $amount);

        return match ($name) {
            'brightness' => ColorFilter::linear($amount, 0.0),
            'contrast' => ColorFilter::linear($amount, 0.5 - 0.5 * $amount),
            'invert' => ColorFilter::linear(1 - 2 * $portion, $portion),
            'grayscale' => ColorFilter::saturation(1 - $portion),
            'saturate' => ColorFilter::saturation($amount),
            'sepia' => ColorFilter::sepia($portion),
            'opacity' => new OpacityFilter($portion),
            default => null,
        };
    }

    private static function amount(string $argument): ?float
    {
        if ($argument === '') {
            return 1.0;
        }
        $number = rtrim($argument, '%');
        if (!is_numeric($number) || (float) $number < 0) {
            return null;
        }

        return $number === $argument ? (float) $number : (float) $number / 100;
    }
}
