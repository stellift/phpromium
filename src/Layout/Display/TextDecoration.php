<?php

declare(strict_types=1);

namespace Phpromium\Layout\Display;

enum TextDecoration
{
    case None;
    case Underline;
    case LineThrough;
    case Overline;

    public static function fromStyle(string $value): self
    {
        return match (true) {
            str_contains($value, 'underline') => self::Underline,
            str_contains($value, 'line-through') => self::LineThrough,
            str_contains($value, 'overline') => self::Overline,
            default => self::None,
        };
    }
}
