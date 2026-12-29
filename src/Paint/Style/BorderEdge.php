<?php

declare(strict_types=1);

namespace Phpromium\Paint\Style;

use Phpromium\Css\Length;

final class BorderEdge
{
    private const HIDDEN_STYLES = ['none', 'hidden'];
    private const KEYWORD_WIDTHS = ['thin' => 1.0, 'medium' => 3.0, 'thick' => 5.0];
    private const CARVED_STYLES = ['inset', 'outset', 'groove', 'ridge'];
    private const CARVED_COLOR = [238, 238, 238, 1.0];
    private const SHADE_STEP = 84;
    private const DARKEST_SHADED = 32;
    private const BRIGHTEST_TINTED = 238;

    /** @param array{int,int,int,float} $color */
    public function __construct(public readonly float $width, public readonly array $color, public readonly string $style) {}

    /** @param array<string,mixed> $style */
    public static function ofSide(array $style, string $side, float $width): self
    {
        $line = $style["border-$side-style"] ?? 'solid';
        $color = strtolower($style["border-$side-color"] ?? 'currentcolor');
        $isCarved = $color === 'currentcolor' && in_array($line, self::CARVED_STYLES, true);

        return new self($width, $isCarved ? self::CARVED_COLOR : StyleColor::parse($color, $style['color']) ?? [0, 0, 0, 0.0], $line);
    }

    /** @param array<string,mixed> $style */
    public static function outline(array $style): ?self
    {
        $line = $style['outline-style'] ?? 'none';
        if (in_array($line, self::HIDDEN_STYLES, true)) {
            return null;
        }
        $value = $style['outline-width'] ?? 'medium';
        $width = self::KEYWORD_WIDTHS[$value] ?? Length::resolve($value, $style['font-size'], 0) ?? 0.0;
        $color = StyleColor::parse($style['outline-color'] ?? 'currentcolor', $style['color'])
            ?? StyleColor::parse('currentcolor', $style['color']);

        return $width > 0 && $color[3] > 0 ? new self($width, $color, $line === 'auto' ? 'solid' : $line) : null;
    }

    public function isVisible(): bool
    {
        return $this->width > 0 && $this->color[3] > 0;
    }

    public function isSolid(): bool
    {
        return !in_array($this->style, ['dashed', 'dotted', 'double', ...self::CARVED_STYLES], true);
    }

    public function looksLike(self $other): bool
    {
        return $this->color === $other->color && $this->style === $other->style;
    }

    /** @return array{int,int,int,float} */
    public function shaded(bool $isDark): array
    {
        [$red, $green, $blue, $alpha] = $this->color;
        $brightest = max($red, $green, $blue);
        $target = match (true) {
            $brightest <= self::DARKEST_SHADED => $brightest + ($isDark ? 1 : 2) * self::SHADE_STEP,
            $isDark => max(0, $brightest - self::SHADE_STEP),
            $brightest >= self::BRIGHTEST_TINTED => $brightest,
            default => min(255, $brightest + self::SHADE_STEP),
        };
        if ($brightest === 0) {
            return [$target, $target, $target, $alpha];
        }

        return [intdiv($red * $target, $brightest), intdiv($green * $target, $brightest), intdiv($blue * $target, $brightest), $alpha];
    }
}
