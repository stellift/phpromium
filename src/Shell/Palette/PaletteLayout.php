<?php

declare(strict_types=1);

namespace Phpromium\Shell\Palette;

use Phpromium\Graphics\PixelBounds;

final class PaletteLayout
{
    public const RADIUS = 14;
    public const INPUT_HEIGHT = 58;
    public const ROW = 44;
    private const MAX_WIDTH = 620;
    private const MARGIN = 16;
    private const PADDING = 8;
    private const TOP_SHARE = 0.16;

    public readonly PixelBounds $panel;

    public function __construct(PixelBounds $page, private readonly int $rowCount)
    {
        $width = min(self::MAX_WIDTH, $page->right - $page->left - 2 * self::MARGIN);
        $left = $page->left + intdiv($page->right - $page->left - $width, 2);
        $top = $page->top + max(self::MARGIN, (int) (($page->bottom - $page->top) * self::TOP_SHARE));
        $height = self::INPUT_HEIGHT + ($rowCount === 0 ? 0 : $rowCount * self::ROW + 2 * self::PADDING);
        $this->panel = new PixelBounds($left, $top, $left + $width, $top + $height);
    }

    public static function rowLimit(PixelBounds $page): int
    {
        $available = ($page->bottom - $page->top) * (1 - self::TOP_SHARE) - self::INPUT_HEIGHT - 3 * self::PADDING;

        return max(0, min(Palette::MAX_SUGGESTIONS, (int) ($available / self::ROW)));
    }

    /** @return PixelBounds relative to the panel */
    public function row(float $index): PixelBounds
    {
        $top = self::INPUT_HEIGHT + self::PADDING + (int) round($index * self::ROW);

        return new PixelBounds(self::PADDING, $top, $this->panel->right - $this->panel->left - self::PADDING, $top + self::ROW);
    }

    public function rowAt(int $x, int $y): ?int
    {
        $index = (int) floor(($y - $this->panel->top - self::INPUT_HEIGHT - self::PADDING) / self::ROW);

        return $this->contains($x, $y) && $index >= 0 && $index < $this->rowCount ? $index : null;
    }

    public function contains(int $x, int $y): bool
    {
        return $this->panel->overlaps($x, $y, $x + 1, $y + 1);
    }

    public function isInInput(int $x, int $y): bool
    {
        return $this->contains($x, $y) && $y < $this->panel->top + self::INPUT_HEIGHT;
    }
}
