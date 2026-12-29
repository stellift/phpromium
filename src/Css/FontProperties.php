<?php

declare(strict_types=1);

namespace Phpromium\Css;

final class FontProperties
{
    private const SHORTHAND = '~(?:^|\s)((?:[\d.]+(?:[a-z]+|%)|(?:calc|min|max|clamp|var)\((?:[^()]|\([^()]*\))*\)|(?:xx?-|xxx-)?(?:small|large)|medium|smaller|larger))(?:\s*/\s*([\d.]+[a-z%]*|normal|calc\([^)]*\)))?\s+(.+)$~is';
    private const ABSOLUTE_SIZES = ['xx-small' => 9.0, 'x-small' => 10.0, 'small' => 13.0, 'medium' => 16.0, 'large' => 18.0, 'x-large' => 24.0, 'xx-large' => 32.0, 'xxx-large' => 48.0];
    private const RELATIVE_SIZES = ['smaller' => 1 / 1.2, 'larger' => 1.2];
    private const FIXED_PITCH_SCALE = 13 / 16;
    private const MAX_SIZE = 300.0;
    private const MIN_BOLD = 600;
    private const GENERIC_FAMILIES = [
        'mono' => '/mono|courier|consol|menlo/',
        'sans' => '/sans|arial|helvetica|verdana|system-ui|segoe|roboto|inter|tahoma/',
        'serif' => '/serif|times|georgia/',
    ];

    public static function adaptSize(float $size, string $previousFamilies, string $families): float
    {
        return match ((int) self::isFixedPitch($families) <=> (int) self::isFixedPitch($previousFamilies)) {
            1 => $size * self::FIXED_PITCH_SCALE,
            -1 => $size / self::FIXED_PITCH_SCALE,
            0 => $size,
        };
    }

    private static function isFixedPitch(string $families): bool
    {
        return strtolower(trim($families)) === 'monospace';
    }

    public static function isKeyword(string $size): bool
    {
        return isset(self::ABSOLUTE_SIZES[strtolower($size)]);
    }

    public static function sizeBasis(string $size, string $parentBasis): string
    {
        $size = strtolower($size);

        return match (true) {
            self::isKeyword($size) => 'relative',
            isset(self::RELATIVE_SIZES[$size]) || preg_match('/^[\d.+-]+(?:em|ex|ch|%)$/', $size) === 1 => $parentBasis,
            default => 'absolute',
        };
    }

    /** @return array<string,string> */
    public static function expandShorthand(string $value): array
    {
        if (!preg_match(self::SHORTHAND, $value, $match)) {
            return [];
        }
        $prefix = substr($value, 0, strlen($value) - strlen($match[0]));

        return self::expandFamily($match[3]) + [
            'font-size' => $match[1],
            'line-height' => $match[2] ?: 'normal',
            'font-weight' => preg_match('/\b(bolder|lighter|bold|[1-9]\d{0,2}|1000)\b/i', $prefix, $weight) ? strtolower($weight[1]) : '400',
            'font-style' => preg_match('/\b(italic|oblique)\b/i', $prefix, $slant) ? strtolower($slant[1]) : 'normal',
        ];
    }

    /** @return array<string,string> */
    public static function expandFamily(string $value): array
    {
        return ['font-family' => self::genericFamily($value), 'font-families' => $value];
    }

    public static function computeSize(string $value, float $parentFontSize): ?float
    {
        $value = strtolower($value);
        $size = isset(self::RELATIVE_SIZES[$value])
            ? $parentFontSize * self::RELATIVE_SIZES[$value]
            : self::ABSOLUTE_SIZES[$value] ?? Length::resolve($value, $parentFontSize, $parentFontSize);

        return $size === null ? null : min(self::MAX_SIZE, max(0.0, $size));
    }

    public static function computeWeight(string $value, string $parentWeight): string
    {
        return match ($value) {
            'normal' => '400',
            'bold' => '700',
            'bolder' => (int) $parentWeight >= self::MIN_BOLD ? '900' : ((int) $parentWeight >= 350 ? '700' : '400'),
            'lighter' => (int) $parentWeight >= self::MIN_BOLD ? ((int) $parentWeight >= 800 ? '700' : '400') : '100',
            default => str_contains($value, '(') ? (string) max(1, min(1000, MathExpression::evaluate($value, 0, null) ?? (float) $parentWeight)) : $value,
        };
    }

    private static function genericFamily(string $value): string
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
