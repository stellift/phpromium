<?php

declare(strict_types=1);

namespace Phpromium\Css;

final class NativeAppearance
{
    private const NO_BACKGROUND = ['background-color' => 'transparent', 'background-image' => 'none'];
    private const NO_BOX = self::NO_BACKGROUND + [
        'border-top-style' => 'none', 'border-right-style' => 'none', 'border-bottom-style' => 'none', 'border-left-style' => 'none',
        'padding-top' => '0', 'padding-right' => '0', 'padding-bottom' => '0', 'padding-left' => '0',
    ];
    private const IGNORED = ['checkbox' => self::NO_BOX, 'radio' => self::NO_BOX, 'slider-horizontal' => self::NO_BACKGROUND];

    /**
     * @param array<string,mixed> $style with an appearance
     * @return array<string,mixed>
     */
    public static function apply(array $style): array
    {
        if ($style['appearance'] === 'progress-bar') {
            return self::isDecorated($style) ? ['appearance' => 'none'] + $style : $style;
        }

        return (self::IGNORED[$style['appearance']] ?? []) + $style;
    }

    /** @param array<string,mixed> $style */
    private static function isDecorated(array $style): bool
    {
        return !in_array($style['background-color'] ?? 'transparent', ['transparent', 'initial'], true)
            || ($style['background-image'] ?? 'none') !== 'none'
            || ($style['border-top-style'] ?? 'none') !== 'none';
    }
}
