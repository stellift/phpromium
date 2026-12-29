<?php

declare(strict_types=1);

namespace Phpromium\Css;

final class Longhands
{
    private const SIDES = ['top', 'right', 'bottom', 'left'];
    private const CORNERS = ['top-left', 'top-right', 'bottom-right', 'bottom-left'];
    private const WIDE_KEYWORDS = ['inherit' => true, 'initial' => true, 'unset' => true, 'revert' => true, 'revert-layer' => true];
    private const MAX_EXPANDED = 20000;

    /** @var array<string,array<string,string>> */
    private static array $expanded = [];

    /** @return array<string,string> empty when the value is invalid */
    public static function expand(string $property, string $value): array
    {
        $key = "$property:$value";
        if (!isset(self::$expanded[$key])) {
            if (count(self::$expanded) > self::MAX_EXPANDED) {
                self::$expanded = [];
            }
            self::$expanded[$key] = self::validate($property, $value);
        }

        return self::$expanded[$key];
    }

    /** @return array<string,string> */
    private static function validate(string $property, string $value): array
    {
        if (isset(self::WIDE_KEYWORDS[strtolower($value)])) {
            return array_fill_keys(self::namesOf($property), strtolower($value));
        }
        $longhands = self::expandValue($property, $value);
        foreach ($longhands as $longhand => $part) {
            if (!ValueGrammar::accepts($longhand, $part)) {
                return [];
            }
            $longhands[$longhand] = ValueGrammar::normalize($longhand, $part);
        }

        return $longhands;
    }

    /** @return non-empty-list<string> */
    public static function namesOf(string $property): array
    {
        return ShorthandNames::LONGHANDS[$property] ?? [$property];
    }

    /** @return array<string,string> */
    private static function expandValue(string $property, string $value): array
    {
        return match ($property) {
            'margin', 'padding' => self::expandSides("$property-", '', $value),
            'inset' => self::expandSides('', '', $value),
            'border-width', 'border-color', 'border-style' => self::expandSides('border-', substr($property, 6), $value),
            'border-radius' => self::expandCorners($value),
            'margin-inline', 'padding-inline' => self::expandPair(strstr($property, '-', true) . '-left', strstr($property, '-', true) . '-right', $value),
            'margin-block', 'padding-block' => self::expandPair(strstr($property, '-', true) . '-top', strstr($property, '-', true) . '-bottom', $value),
            'inset-inline' => self::expandPair('left', 'right', $value),
            'inset-block' => self::expandPair('top', 'bottom', $value),
            'border-inline-width', 'border-inline-style', 'border-inline-color' => self::expandPair('border-left' . substr($property, 13), 'border-right' . substr($property, 13), $value),
            'border-block-width', 'border-block-style', 'border-block-color' => self::expandPair('border-top' . substr($property, 12), 'border-bottom' . substr($property, 12), $value),
            'border' => self::expandLine(self::prefixSides(self::SIDES), $value),
            'border-inline' => self::expandLine(self::prefixSides(['left', 'right']), $value),
            'border-block' => self::expandLine(self::prefixSides(['top', 'bottom']), $value),
            'border-top', 'border-right', 'border-bottom', 'border-left', 'outline' => self::expandLine([$property], $value),
            'background', 'mask' => BackgroundShorthand::expand($property, $value),
            'background-image', 'mask-image' => [$property => BackgroundShorthand::selectImage($value)],
            'font' => FontProperties::expandShorthand($value),
            'font-family' => FontProperties::expandFamily($value),
            'list-style' => self::expandListStyle($value),
            'text-decoration' => self::expandTextDecoration($value),
            'text-wrap' => str_contains($value, 'nowrap') ? ['text-wrap' => $value, 'white-space' => 'nowrap'] : ['text-wrap' => $value],
            'flex' => self::expandFlex($value),
            'flex-flow' => self::expandFlexFlow($value),
            'gap' => self::expandPair('row-gap', 'column-gap', $value),
            'overflow' => self::expandPair('overflow-x', 'overflow-y', $value),
            'place-items', 'place-content', 'place-self' => self::expandPair('align' . substr($property, 5), 'justify' . substr($property, 5), $value),
            'grid', 'grid-template', 'grid-area', 'grid-column', 'grid-row' => GridShorthand::expand($property, $value),
            'columns' => self::expandColumns($value),
            'column-rule' => self::expandLine(['column-rule'], $value),
            'container' => self::expandContainer($value),
            'animation' => AnimationShorthand::expand($value),
            default => [$property => $value],
        };
    }

    /** @return array<string,string> */
    private static function expandColumns(string $value): array
    {
        $longhands = ['column-count' => 'auto', 'column-width' => 'auto'];
        foreach (Splitter::split($value, ' ') as $part) {
            if ($part !== 'auto') {
                $longhands[strspn($part, '0123456789') === strlen($part) ? 'column-count' : 'column-width'] = $part;
            }
        }

        return $longhands;
    }

    /** @return array<string,string> */
    private static function expandContainer(string $value): array
    {
        $parts = Splitter::split($value, '/');

        return ['container-name' => $parts[0] ?? 'none', 'container-type' => $parts[1] ?? 'normal'];
    }

    /** @return array<string,string> */
    private static function expandSides(string $prefix, string $suffix, string $value): array
    {
        return self::distribute(array_map(static fn(string $side) => $prefix . $side . $suffix, self::SIDES), Splitter::split($value, ' '));
    }

    /**
     * @param list<string> $names
     * @param list<string> $parts
     * @return array<string,string>
     */
    private static function distribute(array $names, array $parts): array
    {
        if ($parts === [] || count($parts) > 4) {
            return [];
        }
        $first = $parts[0];
        $second = $parts[1] ?? $first;

        return array_combine($names, [$first, $second, $parts[2] ?? $first, $parts[3] ?? $second]);
    }

    /** @return array<string,string> */
    private static function expandCorners(string $value): array
    {
        $names = array_map(static fn(string $corner) => "border-$corner-radius", self::CORNERS);
        $axes = Splitter::split($value, '/');
        $horizontal = self::distribute($names, Splitter::split($axes[0] ?? '', ' '));
        if (!isset($axes[1])) {
            return $horizontal;
        }
        $vertical = self::distribute($names, Splitter::split($axes[1], ' '));
        foreach ($horizontal as $name => $radius) {
            $horizontal[$name] = "$radius " . ($vertical[$name] ?? $radius);
        }

        return $horizontal;
    }

    /** @return array<string,string> */
    private static function expandPair(string $first, string $second, string $value): array
    {
        $parts = Splitter::split($value, ' ');

        return $parts === [] || count($parts) > 2 ? [] : [$first => $parts[0], $second => $parts[1] ?? $parts[0]];
    }

    /**
     * @param list<string> $sides
     * @return list<string>
     */
    private static function prefixSides(array $sides): array
    {
        return array_map(static fn(string $side) => "border-$side", $sides);
    }

    /**
     * @param list<string> $lines
     * @return array<string,string>
     */
    private static function expandLine(array $lines, string $value): array
    {
        $width = 'medium';
        $style = 'none';
        $color = 'currentcolor';
        foreach (Splitter::split($value, ' ') as $part) {
            if (ValueGrammar::accepts('border-top-style', $part)) {
                $style = $part;
            } elseif (ValueGrammar::isLength($part)) {
                $width = $part;
            } elseif (Color::isValid($part)) {
                $color = $part;
            } else {
                return [];
            }
        }
        $longhands = [];
        foreach ($lines as $line) {
            $longhands["$line-width"] = $width;
            $longhands["$line-style"] = $style;
            $longhands["$line-color"] = $color;
        }

        return $longhands;
    }

    /** @return array<string,string> */
    private static function expandListStyle(string $value): array
    {
        $longhands = ['list-style-type' => 'disc', 'list-style-position' => 'outside', 'list-style-image' => 'none'];
        foreach (Splitter::split($value, ' ') as $part) {
            if ($part === 'inside' || $part === 'outside') {
                $longhands['list-style-position'] = $part;
            } elseif (str_contains($part, '(') && !str_starts_with($part, 'symbols(')) {
                $longhands['list-style-image'] = $part;
            } else {
                $longhands['list-style-type'] = $part;
            }
        }

        return $longhands;
    }

    /** @return array<string,string> */
    private static function expandTextDecoration(string $value): array
    {
        $lines = [];
        $longhands = ['text-decoration-color' => 'currentcolor', 'text-decoration-style' => 'solid', 'text-decoration-thickness' => 'auto'];
        foreach (Splitter::split(strtolower($value), ' ') as $part) {
            if (preg_match('/^(?:none|underline|overline|line-through|blink)$/', $part)) {
                $lines[] = $part;
            } elseif (preg_match('/^(?:solid|double|dotted|dashed|wavy)$/', $part)) {
                $longhands['text-decoration-style'] = $part;
            } elseif (Color::isValid($part)) {
                $longhands['text-decoration-color'] = $part;
            } elseif ($part === 'from-font' || ValueGrammar::isLength($part)) {
                $longhands['text-decoration-thickness'] = $part;
            } else {
                return [];
            }
        }

        return ['text-decoration' => $lines === [] ? 'none' : implode(' ', $lines)] + $longhands;
    }

    /** @return array<string,string> */
    private static function expandFlex(string $value): array
    {
        if ($value === 'none') {
            return ['flex-grow' => '0', 'flex-shrink' => '0', 'flex-basis' => 'auto'];
        }
        $factors = $sizes = [];
        foreach (Splitter::split($value, ' ') as $part) {
            if (is_numeric($part) && count($factors) < 2) {
                $factors[] = $part;
            } else {
                $sizes[] = $part;
            }
        }
        if (count($sizes) > 1) {
            return [];
        }

        return ['flex-grow' => $factors[0] ?? '1', 'flex-shrink' => $factors[1] ?? '1', 'flex-basis' => $sizes[0] ?? '0%'];
    }

    /** @return array<string,string> */
    private static function expandFlexFlow(string $value): array
    {
        $longhands = ['flex-direction' => 'row', 'flex-wrap' => 'nowrap'];
        foreach (Splitter::split($value, ' ') as $part) {
            $longhands[str_contains($part, 'wrap') ? 'flex-wrap' : 'flex-direction'] = $part;
        }

        return $longhands;
    }
}
