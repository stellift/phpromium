<?php

declare(strict_types=1);

namespace Phpromium\Css;

final class ComputedValues
{
    private const RELATIVE_LINE_HEIGHT = '/(?:em|%|\))$/i';
    private const FONT_RELATIVE = ['letter-spacing', 'word-spacing', 'text-indent'];
    private const LIGHT_DARK = '/(?<![\w-])light-dark\(\s*((?:[^(),]|(\((?:[^()]|(?2))*\)))+),\s*((?:[^()]|(?2))*)\)/i';
    private const LINE_CLAMP_DISPLAYS = ['-webkit-box' => 'block', '-webkit-inline-box' => 'inline-block'];
    private const FLEX_DISPLAYS = ['-webkit-box' => 'flex', '-webkit-inline-box' => 'inline-flex'];

    /**
     * @param array<string,mixed> $style
     * @param array<string,string> $declared
     * @param array<string,mixed> $parentStyle
     * @return array<string,mixed>
     */
    public static function finish(array $style, array $declared, array $parentStyle, bool $isDark): array
    {
        $style['display'] ??= 'inline';
        if (isset($declared['font-size'])) {
            $style['font-size'] = FontProperties::computeSize($declared['font-size'], $parentStyle['font-size']) ?? $parentStyle['font-size'];
            $style['font-size-basis'] = FontProperties::sizeBasis($declared['font-size'], $parentStyle['font-size-basis']);
        }
        $previousFamilies = FontProperties::isKeyword($declared['font-size'] ?? '') ? '' : $parentStyle['font-families'];
        if ($style['font-families'] !== $previousFamilies && $style['font-size-basis'] === 'relative') {
            $style['font-size'] = FontProperties::adaptSize($style['font-size'], $previousFamilies, $style['font-families']);
        }
        if (isset($declared['font-weight'])) {
            $style['font-weight'] = FontProperties::computeWeight(strtolower($declared['font-weight']), $parentStyle['font-weight']);
        }
        if (isset($declared['color'])) {
            $color = self::selectScheme($declared['color'], $isDark);
            $style['color'] = strtolower($color) === 'currentcolor' ? $parentStyle['color'] : $color;
        }
        if ($style['color'] === SystemColors::TEXT) {
            $style['color'] = $isDark ? SystemColors::DARK_TEXT : SystemColors::LIGHT_TEXT;
        }
        foreach ($declared as $property => $value) {
            if ($isDark && $property !== 'color' && SystemColors::mayAppearIn($property)) {
                $style[$property] = $value = SystemColors::inDark($value);
            }
            if (strpbrk($value, 'cC(') !== false && $property !== 'color' && $property !== 'content') {
                $style[$property] = self::resolveValue($property, $value, $style[$property], $style['color'], $isDark);
            }
        }

        return self::combine(self::resolveFontRelative($style, $declared), $declared);
    }

    private static function selectScheme(string $value, bool $isDark): string
    {
        if (stripos($value, 'light-dark(') !== false) {
            $value = trim(preg_replace(self::LIGHT_DARK, $isDark ? '$3' : '$1', $value) ?? $value);
        }

        return $isDark ? SystemColors::inDark($value) : $value;
    }

    private static function resolveValue(string $property, string $value, mixed $current, string $color, bool $isDark): mixed
    {
        if (str_starts_with($property, 'border-') && strtolower($value) === 'currentcolor') {
            return $value;
        }
        if (stripos($value, 'currentcolor') !== false || stripos($value, 'light-dark(') !== false) {
            return preg_replace('/(?<![\w-])currentcolor(?![\w-])/i', addcslashes($color, '\\$'), self::selectScheme($value, $isDark));
        }
        if (ValueGrammar::isNumeric($property) && str_contains($value, '(')) {
            $number = MathExpression::evaluate($value, 0, 1.0);
            return $number === null ? $current : (string) $number;
        }

        return $current;
    }

    /**
     * @param array<string,mixed> $style
     * @param array<string,string> $declared
     * @return array<string,mixed>
     */
    private static function resolveFontRelative(array $style, array $declared): array
    {
        $fontSize = $style['font-size'];
        $lineHeight = $declared['line-height'] ?? '';
        if (preg_match(self::RELATIVE_LINE_HEIGHT, $lineHeight)) {
            $pixels = Length::resolve($lineHeight, $fontSize, $fontSize);
            $style['line-height'] = $pixels === null ? (string) (MathExpression::evaluate($lineHeight, $fontSize, $fontSize) ?? 'normal') : self::formatLineHeight($lineHeight, $pixels);
        }
        foreach (self::FONT_RELATIVE as $property) {
            if (isset($declared[$property])) {
                $pixels = str_contains($declared[$property], '%') ? null : Length::resolve($declared[$property], $fontSize, null);
                $style[$property] = $pixels === null ? $style[$property] : $pixels . 'px';
            }
        }

        return $style;
    }

    private static function formatLineHeight(string $source, float $value): string
    {
        $isUnitless = str_contains($source, '(') && !preg_match('/\d(?:[a-z]+|%)/i', $source);

        return $isUnitless ? (string) $value : $value . 'px';
    }

    /**
     * @param array<string,mixed> $style
     * @param array<string,string> $declared
     * @return array<string,mixed>
     */
    private static function combine(array $style, array $declared): array
    {
        if (isset($style['appearance'])) {
            $style = NativeAppearance::apply($style);
        }
        if (isset(self::FLEX_DISPLAYS[$style['display']])) {
            $isClamped = ($style['-webkit-line-clamp'] ?? 'none') !== 'none';
            $style['display'] = $isClamped ? self::LINE_CLAMP_DISPLAYS[$style['display']] : self::FLEX_DISPLAYS[$style['display']];
            if (!$isClamped && ($style['-webkit-box-orient'] ?? '') === 'vertical') {
                $style['flex-direction'] ??= 'column';
            }
        }
        if (isset($declared['overflow-x']) || isset($declared['overflow-y'])) {
            $style = self::combineOverflow($style);
        }
        foreach (['grid-column', 'grid-row'] as $axis) {
            if (isset($style["$axis-start"]) || isset($style["$axis-end"])) {
                $style[$axis] = ($style["$axis-start"] ?? 'auto') . ' / ' . ($style["$axis-end"] ?? 'auto');
            }
        }

        return isset($declared['translate']) || isset($declared['rotate']) || isset($declared['scale']) ? self::combineTransform($style) : $style;
    }

    /**
     * @param array<string,mixed> $style
     * @return array<string,mixed>
     */
    private static function combineOverflow(array $style): array
    {
        $horizontal = $style['overflow-x'] ?? 'visible';
        $vertical = $style['overflow-y'] ?? 'visible';
        $isScrollable = static fn(string $value) => $value !== 'visible' && $value !== 'clip';
        if ($isScrollable($horizontal) !== $isScrollable($vertical)) {
            $scrollable = ['visible' => 'auto', 'clip' => 'hidden'];
            $horizontal = $scrollable[$horizontal] ?? $horizontal;
            $vertical = $scrollable[$vertical] ?? $vertical;
        }
        $style['overflow-x'] = $horizontal;
        $style['overflow-y'] = $vertical;
        $style['overflow'] = $horizontal === $vertical ? $horizontal : "$horizontal $vertical";

        return $style;
    }

    /**
     * @param array<string,mixed> $style
     * @return array<string,mixed>
     */
    private static function combineTransform(array $style): array
    {
        $functions = [];
        foreach (['translate', 'rotate', 'scale'] as $property) {
            $value = $style[$property] ?? 'none';
            if ($value !== 'none') {
                $parts = array_slice(Splitter::split($value, ' '), 0, $property === 'rotate' ? 1 : 2);
                $functions[] = "$property(" . implode(', ', $parts) . ')';
            }
        }
        $transform = $style['transform'] ?? 'none';
        if ($transform !== 'none') {
            $functions[] = $transform;
        }
        if ($functions !== []) {
            $style['transform'] = implode(' ', $functions);
        }

        return $style;
    }
}
