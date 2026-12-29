<?php

declare(strict_types=1);

namespace Phpromium\Layout\Display;

enum TextDecoration
{
    case None;
    case Underline;
    case LineThrough;

    public static function fromStyle(string $value): self
    {
        return match (true) {
            str_contains($value, 'underline') => self::Underline,
            str_contains($value, 'line-through') => self::LineThrough,
            default => self::None,
        };
    }
}
