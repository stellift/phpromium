<?php

declare(strict_types=1);

namespace Phpromium\Css;

final class FontProperties
{
    private const SHORTHAND = '~(?:^|\s)([\d.]+(?:px|em|rem|pt|%))(?:\s*/\s*([\d.]+[a-z%]*))?\s+(.+)$~';
    private const ABSOLUTE_SIZES = ['xx-small' => 9.0, 'x-small' => 10.0, 'small' => 13.0, 'medium' => 16.0, 'large' => 18.0, 'x-large' => 24.0, 'xx-large' => 32.0];
    private const RELATIVE_SIZES = ['smaller' => .83, 'larger' => 1.2];
    private const MAX_SIZE = 300.0;
    private const GENERIC_FAMILIES = [
        'mono' => '/mono|courier|consol|menlo/',
        'sans' => '/sans|arial|helvetica|verdana|system-ui|segoe|roboto|inter|tahoma/',
        'serif' => '/serif|times|georgia/',
    ];

    /** @return array<string,string|float> */
    public static function expandShorthand(string $value, float $parentFontSize): array
    {
        if (!preg_match(self::SHORTHAND, $value, $match)) {
            return [];
        }

        return self::expandSize($match[1], $parentFontSize) + [
            'line-height' => $match[2] ?: 'normal',
            'font-family' => self::genericFamily($match[3]),
            'font-weight' => preg_match('/\b(bold|[1-9]00)\b/', $value, $weight) ? $weight[1] : '400',
            'font-style' => str_contains($value, 'italic') ? 'italic' : 'normal',
        ];
    }

    /** @return array<string,float> */
    public static function expandSize(string $value, float $parentFontSize): array
    {
        $size = isset(self::RELATIVE_SIZES[$value])
            ? $parentFontSize * self::RELATIVE_SIZES[$value]
            : self::ABSOLUTE_SIZES[$value] ?? Length::resolve($value, $parentFontSize, $parentFontSize);

        return $size === null ? [] : ['font-size' => min(self::MAX_SIZE, max(0.0, $size))];
    }

    public static function genericFamily(string $value): string
    {
        foreach (explode(',', strtolower($value)) as $family) {
            foreach (self::GENERIC_FAMILIES as $generic => $pattern) {
                if (preg_match($pattern, $family)) {
                    return $generic;
                }
            }
        }

        return 'sans';
    }
}
