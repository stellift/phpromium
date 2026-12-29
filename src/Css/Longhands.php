<?php

declare(strict_types=1);

namespace Phpromium\Css;

final class Longhands
{
    private const SIDES = ['top', 'right', 'bottom', 'left'];

    /** @return array<string,string|float> */
    public static function expand(string $property, string $value, string $currentColor, float $parentFontSize): array
    {
        return match ($property) {
            'margin', 'padding' => self::expandSides("$property-", '', $value),
            'inset' => self::expandSides('', '', $value),
            'border-width', 'border-color', 'border-style' => self::expandSides('border-', substr($property, 6), $value),
            'margin-inline', 'padding-inline' => self::expandAxis(strstr($property, '-', true), 'left', 'right', $value),
            'margin-block', 'padding-block' => self::expandAxis(strstr($property, '-', true), 'top', 'bottom', $value),
            'border' => self::expandBorder(self::SIDES, $value, $currentColor),
            'border-top', 'border-right', 'border-bottom', 'border-left' => self::expandBorder([substr($property, 7)], $value, $currentColor),
            'background' => ['background-color' => self::findBackgroundColor($value)],
            'background-color' => self::expandBackgroundColor($value, $currentColor),
            'color' => Color::parse($value) === null ? [] : ['color' => $value],
            'font' => FontProperties::expandShorthand($value, $parentFontSize),
            'font-size' => FontProperties::expandSize($value, $parentFontSize),
            'font-family' => ['font-family' => FontProperties::genericFamily($value)],
            'list-style' => preg_match('/\b(none|disc|circle|square|decimal)\b/', $value, $match) ? ['list-style-type' => $match[1]] : [],
            'text-decoration-line' => ['text-decoration' => $value],
            'flex' => self::expandFlex($value),
            'flex-flow' => self::expandFlexFlow($value),
            'gap', 'grid-gap' => self::expandGap($value),
            default => [$property => $value],
        };
    }

    /** @return array<string,string> */
    private static function expandSides(string $prefix, string $suffix, string $value): array
    {
        $parts = Splitter::split($value, ' ');
        if ($parts === []) {
            return [];
        }
        $top = $parts[0];
        $right = $parts[1] ?? $top;

        return [
            "{$prefix}top$suffix" => $top,
            "{$prefix}right$suffix" => $right,
            "{$prefix}bottom$suffix" => $parts[2] ?? $top,
            "{$prefix}left$suffix" => $parts[3] ?? $right,
        ];
    }

    /** @return array<string,string> */
    private static function expandAxis(string $box, string $startSide, string $endSide, string $value): array
    {
        $parts = Splitter::split($value, ' ');

        return $parts === [] ? [] : ["$box-$startSide" => $parts[0], "$box-$endSide" => $parts[1] ?? $parts[0]];
    }

    /**
     * @param list<string> $sides
     * @return array<string,string>
     */
    private static function expandBorder(array $sides, string $value, string $currentColor): array
    {
        $width = '3px';
        $style = 'none';
        $color = $currentColor;
        foreach (Splitter::split($value, ' ') as $part) {
            if (preg_match('/^(none|hidden|solid|dashed|dotted|double|groove|ridge|inset|outset)$/', $part)) {
                $style = $part;
            } elseif (preg_match('/^[\d.]/', $part)) {
                $width = $part;
            } elseif ($part === 'thin') {
                $width = '1px';
            } elseif (self::isPaint($part)) {
                $color = $part;
            }
        }
        $longhands = [];
        foreach ($sides as $side) {
            $longhands["border-$side-width"] = $width;
            $longhands["border-$side-style"] = $style;
            $longhands["border-$side-color"] = $color;
        }

        return $longhands;
    }

    private static function isPaint(string $value): bool
    {
        return $value === 'transparent' || Color::parse($value) !== null;
    }

    private static function findBackgroundColor(string $value): string
    {
        if (preg_match('/gradient\(.*?(#[0-9a-f]{3,8}|rgba?\([^)]*\))/i', $value, $match)) {
            return $match[1];
        }
        $colors = array_filter(Splitter::split($value, ' '), static fn(string $part) => Color::parse($part) !== null);

        return array_last($colors) ?? 'transparent';
    }

    /** @return array<string,string> */
    private static function expandBackgroundColor(string $value, string $currentColor): array
    {
        $color = strtolower($value) === 'currentcolor' ? $currentColor : $value;

        return self::isPaint($color) ? ['background-color' => $color] : [];
    }

    /** @return array<string,string> */
    private static function expandFlex(string $value): array
    {
        if ($value === 'none') {
            return ['flex-grow' => '0', 'flex-shrink' => '0'];
        }
        if ($value === 'auto') {
            return ['flex-grow' => '1'];
        }
        $factors = $sizes = [];
        foreach (Splitter::split($value, ' ') as $part) {
            if (is_numeric($part)) {
                $factors[] = $part;
            } else {
                $sizes[] = $part;
            }
        }

        return ['flex-grow' => $factors[0] ?? '1', 'flex-shrink' => $factors[1] ?? '1', 'flex-basis' => $sizes[0] ?? '0px'];
    }

    /** @return array<string,string> */
    private static function expandFlexFlow(string $value): array
    {
        $longhands = [];
        foreach (Splitter::split($value, ' ') as $part) {
            $longhands[str_contains($part, 'wrap') ? 'flex-wrap' : 'flex-direction'] = $part;
        }

        return $longhands;
    }

    /** @return array<string,string> */
    private static function expandGap(string $value): array
    {
        $parts = Splitter::split($value, ' ');
        $rowGap = $parts[0] ?? '0';

        return ['row-gap' => $rowGap, 'column-gap' => $parts[1] ?? $rowGap];
    }
}
