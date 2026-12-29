<?php

declare(strict_types=1);

namespace Phpromium\Css;

final class InheritedProperties
{
    public const INITIAL = [
        'color' => SystemColors::TEXT,
        'font-size' => 16.0,
        'font-size-basis' => 'relative',
        'font-weight' => '400',
        'font-style' => 'normal',
        'font-family' => 'serif',
        'font-families' => 'serif',
        'line-height' => 'normal',
        'text-align' => 'left',
        'white-space' => 'normal',
        'list-style-type' => 'disc',
        'list-style-position' => 'outside',
        'text-transform' => 'none',
        'text-indent' => '0px',
        'text-shadow' => 'none',
        'visibility' => 'visible',
        'text-decoration' => 'none',
        'border-collapse' => 'separate',
        'letter-spacing' => 'normal',
        'word-spacing' => 'normal',
        'word-break' => 'normal',
        'overflow-wrap' => 'normal',
        'cursor' => 'auto',
        'direction' => 'ltr',
        'pointer-events' => 'auto',
    ];

    private const OPTIONAL = [
        'fill', 'fill-opacity', 'fill-rule', 'stroke', 'stroke-width', 'stroke-opacity', 'stroke-linecap', 'stroke-linejoin',
        'stroke-dasharray', 'stroke-dashoffset', 'stroke-miterlimit', 'clip-rule', 'paint-order', 'text-anchor', 'border-spacing',
        'caption-side', 'empty-cells', 'list-style-image', 'quotes', 'tab-size', 'text-wrap', 'font-variant', 'font-stretch',
        'font-kerning', 'font-optical-sizing',
        'font-feature-settings', 'font-variation-settings', 'color-scheme', 'accent-color', 'caret-color', 'user-select', 'hyphens',
        'text-align-last', 'text-justify', 'writing-mode', 'orphans', 'widows', '-webkit-text-fill-color', '-webkit-text-stroke',
        'text-decoration-color', 'text-decoration-style', 'text-decoration-thickness', 'text-underline-offset', 'scrollbar-color',
    ];

    /** @var ?array<string,int|string|float> */
    private static ?array $names = null;

    public static function contains(string $property): bool
    {
        return isset((self::$names ??= self::INITIAL + array_flip(self::OPTIONAL))[$property]);
    }

    /**
     * @param array<string,mixed> $style
     * @return array<string,mixed>
     */
    public static function select(array $style): array
    {
        return array_intersect_key($style, self::$names ??= self::INITIAL + array_flip(self::OPTIONAL));
    }
}
