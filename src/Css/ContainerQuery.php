<?php

declare(strict_types=1);

namespace Phpromium\Css;

final class ContainerQuery
{
    private const NAME = '/^\s*(?!not\b)[a-z_-][\w-]*\s+(?=\(|not\b|style\()/i';

    public static function matches(string $query): bool
    {
        return Condition::evaluate(preg_replace(self::NAME, '', $query), self::testFeature(...)) === true;
    }

    private static function testFeature(string $feature, string $function): ?bool
    {
        if ($function !== '') {
            return null;
        }
        $orientation = Viewport::$width > Viewport::$height ? 'landscape' : 'portrait';
        if (preg_match('/^orientation\s*:\s*(\w+)$/i', $feature, $match)) {
            return strtolower($match[1]) === $orientation;
        }

        return (new FeatureRange([
            'width' => Viewport::$width,
            'inline-size' => Viewport::$width,
            'height' => Viewport::$height,
            'block-size' => Viewport::$height,
            'aspect-ratio' => Viewport::$width / Viewport::$height,
        ]))->test($feature);
    }
}
