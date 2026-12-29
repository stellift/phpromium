<?php

declare(strict_types=1);

namespace Phpromium\Css;

final class MediaQuery
{
    private const MEDIA_TYPES = ['all' => true, 'screen' => true, 'only' => true];
    private const DISABLED_VALUES = ['none', 'no-preference'];
    private const PREFERENCES = [
        'prefers-reduced-motion' => 'no-preference',
        'prefers-reduced-transparency' => 'no-preference',
        'prefers-reduced-data' => 'no-preference',
        'prefers-contrast' => 'no-preference',
        'forced-colors' => 'none',
        'inverted-colors' => 'none',
        'hover' => 'hover',
        'any-hover' => 'hover',
        'pointer' => 'fine',
        'any-pointer' => 'fine',
        'update' => 'fast',
        'scripting' => 'enabled',
        'display-mode' => 'browser',
        'color-gamut' => 'srgb',
        'dynamic-range' => 'standard',
        'overflow-block' => 'scroll',
        'overflow-inline' => 'scroll',
    ];

    /** @var array<string,bool> */
    private static array $results = [];

    public static function matches(string $query): bool
    {
        return self::$results[$query . '|' . Viewport::$width . 'x' . Viewport::$height . ColorScheme::current()] ??= self::matchesAny($query);
    }

    public static function dependsOnColorScheme(string $query): bool
    {
        return stripos($query, 'prefers-color-scheme') !== false;
    }

    private static function matchesAny(string $query): bool
    {
        return trim($query) === ''
            || array_any(Splitter::split($query, ','), static fn(string $alternative) => Condition::evaluate($alternative, self::testFeature(...)) === true);
    }

    private static function testFeature(string $feature, string $function): ?bool
    {
        if ($function === 'type') {
            return self::MEDIA_TYPES[$feature] ?? false;
        }
        if ($function !== '') {
            return null;
        }
        $feature = strtolower($feature);
        [$name, $value] = array_map(trim(...), explode(':', $feature, 2)) + [1 => null];
        $preference = match ($name) {
            'orientation' => Viewport::$width > Viewport::$height ? 'landscape' : 'portrait',
            'prefers-color-scheme' => ColorScheme::current(),
            default => self::PREFERENCES[$name] ?? null,
        };
        if ($preference !== null) {
            return $value === null ? !in_array($preference, self::DISABLED_VALUES, true) : $value === $preference;
        }

        return (new FeatureRange(self::measures()))->test($feature);
    }

    /** @return array<string,float> */
    private static function measures(): array
    {
        return [
            'width' => Viewport::$width,
            'height' => Viewport::$height,
            'device-width' => Viewport::$width,
            'device-height' => Viewport::$height,
            'aspect-ratio' => Viewport::$width / Viewport::$height,
            'device-aspect-ratio' => Viewport::$width / Viewport::$height,
            'resolution' => 1.0,
            '-webkit-device-pixel-ratio' => 1.0,
            'device-pixel-ratio' => 1.0,
            'color' => 8.0,
            'color-index' => 0.0,
            'monochrome' => 0.0,
            'grid' => 0.0,
        ];
    }
}
