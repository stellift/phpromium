<?php

declare(strict_types=1);

namespace Phpromium\Paint\Style;

use Phpromium\Css\Length;

final class BorderEdge
{
    private const HIDDEN_STYLES = ['none', 'hidden'];
    private const KEYWORD_WIDTHS = ['thin' => 1.0, 'medium' => 3.0, 'thick' => 5.0];
    private const SHADE = 0.6;

    /** @param array{int,int,int,float} $color */
    public function __construct(public readonly float $width, public readonly array $color, public readonly string $style) {}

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
        return !in_array($this->style, ['dashed', 'dotted', 'double', 'groove', 'ridge', 'inset', 'outset'], true);
    }

    public function looksLike(self $other): bool
    {
        return $this->color === $other->color && $this->style === $other->style;
    }

    /** @return array{int,int,int,float} */
    public function shaded(bool $isDark): array
    {
        [$red, $green, $blue, $alpha] = $this->color;

        return $isDark ? [(int) ($red * self::SHADE), (int) ($green * self::SHADE), (int) ($blue * self::SHADE), $alpha] : $this->color;
    }
}
