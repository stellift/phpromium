<?php

declare(strict_types=1);

namespace Phpromium\Css;

final class ColorFunction
{
    private const CHANNELS = [
        'rgb' => ['r', 'g', 'b'],
        'hsl' => ['h', 's', 'l'],
        'hwb' => ['h', 'w', 'b'],
        'lab' => ['l', 'a', 'b'],
        'lch' => ['l', 'c', 'h'],
        'oklab' => ['l', 'a', 'b'],
        'oklch' => ['l', 'c', 'h'],
    ];
    private const PERCENTAGE_SCALES = [
        'rgb' => [255.0, 255.0, 255.0],
        'hsl' => [360.0, 100.0, 100.0],
        'hwb' => [360.0, 100.0, 100.0],
        'lab' => [100.0, 125.0, 125.0],
        'lch' => [100.0, 150.0, 360.0],
        'oklab' => [1.0, .4, .4],
        'oklch' => [1.0, .4, 360.0],
    ];
    private const ANGLE_UNITS = ['deg' => 1.0, 'grad' => .9, 'rad' => 180 / M_PI, 'turn' => 360.0];

    /** @return ?array{int,int,int,float} */
    public static function parse(string $space, string $arguments): ?array
    {
        $arguments = trim($arguments);
        $origin = null;
        if (str_starts_with($arguments, 'from ')) {
            $parts = Splitter::split(substr($arguments, 5), ' ');
            $origin = Color::parse(array_shift($parts) ?? '');
            $arguments = implode(' ', $parts);
            if ($origin === null) {
                return null;
            }
        }
        $components = Splitter::split(strtr($arguments, [',' => ' ', '/' => ' ']), ' ');
        if (str_contains($arguments, '(')) {
            $components = self::splitNested($arguments);
        }
        if ($space === 'color') {
            $space = array_shift($components) ?? '';
            if ($origin !== null || !ColorSpace::isPredefined($space)) {
                return null;
            }
        }
        if (count($components) < 3 || count($components) > 4) {
            return null;
        }

        return self::build($space, $components, $origin);
    }

    /** @return list<string> */
    private static function splitNested(string $arguments): array
    {
        $components = [];
        foreach (Splitter::split($arguments, '/') as $section) {
            foreach (Splitter::split($section, ',') as $part) {
                array_push($components, ...Splitter::split($part, ' '));
            }
        }

        return $components;
    }

    /**
     * @param list<string> $components
     * @param ?array{int,int,int,float} $origin
     * @return ?array{int,int,int,float}
     */
    private static function build(string $space, array $components, ?array $origin): ?array
    {
        $variables = $origin === null ? [] : self::originVariables($space, $origin);
        $channels = [];
        foreach (array_slice($components, 0, 3) as $index => $component) {
            $channel = self::parseChannel($component, self::PERCENTAGE_SCALES[$space][$index] ?? 1.0, $variables);
            if ($channel === null) {
                return null;
            }
            $channels[] = $channel;
        }
        $alpha = isset($components[3]) ? self::parseChannel($components[3], 1.0, $variables) : $origin[3] ?? 1.0;

        return $alpha === null ? null : ColorSpace::toRgb($space, $channels, max(0.0, min(1.0, $alpha)));
    }

    /**
     * @param array{int,int,int,float} $origin
     * @return array<string,float>
     */
    private static function originVariables(string $space, array $origin): array
    {
        return array_combine(self::CHANNELS[$space], ColorSpace::fromRgb($space, $origin)) + ['alpha' => $origin[3]];
    }

    /** @param array<string,float> $variables */
    private static function parseChannel(string $component, float $percentageScale, array $variables): ?float
    {
        if ($component === 'none') {
            return 0.0;
        }
        if (isset($variables[$component])) {
            return $variables[$component];
        }
        if (is_numeric($component)) {
            return (float) $component;
        }
        if (preg_match('/^([+-]?[\d.]+(?:e[+-]?\d+)?)(%|deg|grad|rad|turn)$/', $component, $match)) {
            return (float) $match[1] * ($match[2] === '%' ? $percentageScale / 100 : self::ANGLE_UNITS[$match[2]]);
        }
        if (!str_contains($component, '(')) {
            return null;
        }
        $component = preg_replace_callback('/(?<![\w-])[a-z]+(?![\w(-])/', static fn(array $match) => (string) ($variables[$match[0]] ?? $match[0]), $component);

        return MathExpression::evaluate($component, 0, $percentageScale);
    }
}
