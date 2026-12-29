<?php

declare(strict_types=1);

namespace Phpromium\Graphics;

enum PngColorType: int
{
    case Grayscale = 0;
    case Rgb = 2;
    case Palette = 3;
    case GrayscaleAlpha = 4;
    case Rgba = 6;

    public function channels(): int
    {
        return match ($this) {
            self::Grayscale, self::Palette => 1,
            self::GrayscaleAlpha => 2,
            self::Rgb => 3,
            self::Rgba => 4,
        };
    }

    public function hasAlpha(): bool
    {
        return $this === self::GrayscaleAlpha || $this === self::Rgba;
    }
}
