<?php

declare(strict_types=1);

namespace Phpromium\Graphics;

final class AlphaSource implements PixelSource
{
    private const REPEATED_BYTE = 0x01010101;

    /** @var array<int,string> */
    private array $rows = [];

    public function __construct(private readonly PixelSource $source) {}

    public function width(): int
    {
        return $this->source->width();
    }

    public function height(): int
    {
        return $this->source->height();
    }

    public function isOpaque(): bool
    {
        return $this->source->isOpaque();
    }

    public function row(int $y): string
    {
        return $this->rows[$y] ??= $this->isOpaque() ? str_repeat("\xff", $this->width() * 4) : self::spreadAlpha($this->source->row($y));
    }

    private static function spreadAlpha(string $pixels): string
    {
        $spread = [];
        foreach (unpack('V*', $pixels) as $pixel) {
            $spread[] = ($pixel >> 24) * self::REPEATED_BYTE;
        }

        return pack('V*', ...$spread);
    }
}
