<?php

declare(strict_types=1);

namespace Phpromium\Css;

use Phpromium\Graphics\Font;

final class FontUnits
{
    private const LENGTH = '/(?<![\w#.-])([+-]?(?:\d+\.?\d*|\.\d+)(?:e[+-]?\d+)?)(ex|ch)\b/i';

    /** @param array<string,string> $declared */
    public static function areIn(array $declared): bool
    {
        return preg_match(self::LENGTH, implode(' ', $declared)) === 1;
    }

    /**
     * @param array<string,string> $declared
     * @param array<string,mixed> $parentStyle
     * @return array<string,string>
     */
    public static function resolveFontSize(array $declared, array $parentStyle): array
    {
        if (isset($declared['font-size'])) {
            $declared['font-size'] = self::measure($declared['font-size'], $parentStyle);
        }

        return $declared;
    }

    /**
     * @param array<string,string> $declared
     * @param array<string,mixed> $style
     * @return array<string,string>
     */
    public static function resolve(array $declared, array $style): array
    {
        foreach ($declared as $property => $value) {
            if (strpbrk($value, '"\'') === false && !str_contains($value, 'url(')) {
                $declared[$property] = self::measure($value, $style);
            }
        }

        return $declared;
    }

    /** @param array<string,mixed> $style */
    private static function measure(string $value, array $style): string
    {
        return preg_replace_callback(self::LENGTH, static fn(array $match) => $match[1] * self::unit(strtolower($match[2]), $style) . 'px', $value) ?? $value;
    }

    /** @param array<string,mixed> $style */
    private static function unit(string $name, array $style): float
    {
        $font = Font::pick($style);

        return $name === 'ex' ? $font->xHeight * $style['font-size'] : $font->width('0', $style['font-size']);
    }
}
