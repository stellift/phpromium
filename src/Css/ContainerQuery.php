<?php

declare(strict_types=1);

namespace Phpromium\Css;

final class ContainerQuery
{
    /** @param array{float,float} $size */
    public static function matches(string $query, array $size): bool
    {
        return Condition::evaluate($query, static fn(string $feature, string $function) => self::testFeature($feature, $function, $size)) === true;
    }

    /** @param array{float,float} $size */
    private static function testFeature(string $feature, string $function, array $size): ?bool
    {
        if ($function !== '') {
            return null;
        }
        [$width, $height] = $size;
        $orientation = $width > $height ? 'landscape' : 'portrait';
        if (preg_match('/^orientation\s*:\s*(\w+)$/i', $feature, $match)) {
            return strtolower($match[1]) === $orientation;
        }

        return (new FeatureRange([
            'width' => $width,
            'inline-size' => $width,
            'height' => $height,
            'block-size' => $height,
            'aspect-ratio' => $height > 0 ? $width / $height : 0.0,
        ]))->test($feature);
    }
}
