<?php

declare(strict_types=1);

namespace Phpromium\Css;

final class SystemColors
{
    public const TEXT = 'canvastext';
    public const LIGHT_TEXT = '#000';
    public const DARK_TEXT = '#fff';
    private const DARK = [
        'canvas' => '#121212',
        'canvastext' => self::DARK_TEXT,
        'linktext' => '#9e9eff',
        'visitedtext' => '#d0adf0',
        'buttonface' => '#6b6b6b',
        'buttontext' => '#fff',
        'buttonborder' => '#fff',
        'field' => '#3b3b3b',
        'fieldtext' => '#fff',
        'selecteditem' => '#99c8ff',
        'selecteditemtext' => '#3b3b3b',
    ];
    private const NAMES = '/(?<![\w-])(?:canvas(?:text)?|(?:link|visited|button)text|button(?:face|border)|field(?:text)?|selecteditem(?:text)?)(?![\w-])/i';
    private const PAINTS = ['background-image' => true, 'box-shadow' => true, 'text-shadow' => true, 'fill' => true, 'stroke' => true, 'filter' => true];
    private const MAX_RESOLVED = 5000;

    /** @var array<string,string> */
    private static array $resolved = [];

    public static function mayAppearIn(string $property): bool
    {
        return isset(self::PAINTS[$property]) || str_ends_with($property, 'color');
    }

    public static function inDark(string $value): string
    {
        if (count(self::$resolved) > self::MAX_RESOLVED) {
            self::$resolved = [];
        }

        return self::$resolved[$value] ??= preg_replace_callback(self::NAMES, static fn(array $match) => self::DARK[strtolower($match[0])], $value) ?? $value;
    }
}
