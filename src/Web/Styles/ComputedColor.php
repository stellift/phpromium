<?php

declare(strict_types=1);

namespace Phpromium\Web\Styles;

use Phpromium\Css\Color;

final class ComputedColor
{
    private const CURRENT = 'currentcolor';
    private const SIDES = ['border-top-color', 'border-right-color', 'border-bottom-color', 'border-left-color'];
    private const INITIAL = [
        'color' => 'black',
        'background-color' => 'transparent',
        'border-top-color' => self::CURRENT,
        'border-right-color' => self::CURRENT,
        'border-bottom-color' => self::CURRENT,
        'border-left-color' => self::CURRENT,
        'outline-color' => self::CURRENT,
        'text-decoration-color' => self::CURRENT,
        'text-emphasis-color' => self::CURRENT,
        'column-rule-color' => self::CURRENT,
        'caret-color' => self::CURRENT,
        '-webkit-text-fill-color' => self::CURRENT,
        '-webkit-text-stroke-color' => self::CURRENT,
        'fill' => 'black',
        'stroke' => 'none',
        'stop-color' => 'black',
        'accent-color' => 'auto',
    ];
    private const KEEPS_NOTATION = '/^\s*(?:lab|lch|oklab|oklch|color|color-mix)\(/i';

    /** @param array<string,mixed> $style */
    public static function read(array $style, string $name): ?string
    {
        if ($name === 'border-color') {
            return self::shorthand(array_map(static fn(string $side) => self::longhand($style, $side), self::SIDES));
        }

        return isset(self::INITIAL[$name]) ? self::longhand($style, $name) : null;
    }

    /** @param array<string,mixed> $style */
    private static function longhand(array $style, string $name): string
    {
        $value = (string) ($style[$name] ?? self::INITIAL[$name]);
        if (strtolower($value) === self::CURRENT) {
            $value = (string) ($style['color'] ?? self::INITIAL['color']);
        }

        return self::serialize($value);
    }

    /** @param array{string,string,string,string} $sides */
    private static function shorthand(array $sides): string
    {
        [$top, $right, $bottom, $left] = $sides;

        return implode(' ', match (true) {
            $left !== $right => $sides,
            $bottom !== $top => [$top, $right, $bottom],
            $right !== $top => [$top, $right],
            default => [$top],
        });
    }

    public static function serialize(string $value): string
    {
        if (strtolower($value) === 'transparent') {
            return 'rgba(0, 0, 0, 0)';
        }
        $color = preg_match(self::KEEPS_NOTATION, $value) === 1 ? null : Color::parse($value);
        if ($color === null) {
            return $value;
        }
        [$red, $green, $blue, $alpha] = $color;

        return $alpha >= 1.0 ? "rgb($red, $green, $blue)" : "rgba($red, $green, $blue, " . self::opacity($alpha) . ')';
    }

    private static function opacity(float $alpha): string
    {
        $short = round($alpha, 2);

        return (string) (round($short * 255) === round($alpha * 255) ? $short : round($alpha, 3));
    }
}
