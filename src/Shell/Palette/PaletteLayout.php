<?php

declare(strict_types=1);

namespace Phpromium\Shell\Palette;

use Phpromium\Graphics\PixelBounds;
use Phpromium\Shell\Toolbar\AddressPainter;

final class PaletteLayout
{
    public const RADIUS = 14;
    public const INPUT_HEIGHT = 58;
    public const ROW = 44;
    private const MAX_WIDTH = 620;
    private const MARGIN = 16;
    private const GAP = 4;
    private const PADDING = 8;
    private const HANGING_PADDING = 4;
    private const HANGING_ICON_LEFT = AddressPainter::ICON_LEFT - self::HANGING_PADDING;
    private const HANGING_TITLE_LEFT = AddressPainter::TEXT_LEFT - self::HANGING_PADDING;
    private const ICON_LEFT = 14;
    private const TITLE_LEFT = 44;
    private const TOP_SHARE = 0.16;

    public readonly PixelBounds $panel;

    private function __construct(
        int $left,
        int $top,
        int $width,
        private readonly int $rowCount,
        public readonly int $inputHeight = self::INPUT_HEIGHT,
        private readonly int $padding = self::PADDING,
        public readonly int $iconLeft = self::ICON_LEFT,
        public readonly int $titleLeft = self::TITLE_LEFT,
    ) {
        $height = $inputHeight + ($rowCount === 0 ? 0 : $rowCount * self::ROW + 2 * $padding);
        $this->panel = new PixelBounds($left, $top, $left + $width, $top + $height);
    }

    public static function centred(PixelBounds $page, int $rowCount): self
    {
        $width = min(self::MAX_WIDTH, $page->right - $page->left - 2 * self::MARGIN);
        $left = $page->left + intdiv($page->right - $page->left - $width, 2);
        $top = $page->top + max(self::MARGIN, (int) (($page->bottom - $page->top) * self::TOP_SHARE));

        return new self($left, $top, $width, $rowCount);
    }

    /** @param PixelBounds $field the panel hangs below it, inside the page */
    public static function below(PixelBounds $field, PixelBounds $page, int $rowCount): self
    {
        return new self($field->left, $page->top + self::GAP, $field->right - $field->left, $rowCount, 0, self::HANGING_PADDING, self::HANGING_ICON_LEFT, self::HANGING_TITLE_LEFT);
    }

    public static function rowLimitBelow(PixelBounds $page): int
    {
        return max(0, min(Palette::MAX_SUGGESTIONS, intdiv($page->bottom - $page->top - 2 * self::GAP - 2 * self::HANGING_PADDING, self::ROW)));
    }

    public static function rowLimit(PixelBounds $page): int
    {
        $available = ($page->bottom - $page->top) * (1 - self::TOP_SHARE) - self::INPUT_HEIGHT - 3 * self::PADDING;

        return max(0, min(Palette::MAX_SUGGESTIONS, (int) ($available / self::ROW)));
    }

    /** @return PixelBounds relative to the panel */
    public function row(float $index): PixelBounds
    {
        $top = $this->inputHeight + $this->padding + (int) round($index * self::ROW);

        return new PixelBounds($this->padding, $top, $this->panel->right - $this->panel->left - $this->padding, $top + self::ROW);
    }

    public function rowAt(int $x, int $y): ?int
    {
        $index = (int) floor(($y - $this->panel->top - $this->inputHeight - $this->padding) / self::ROW);

        return $this->contains($x, $y) && $index >= 0 && $index < $this->rowCount ? $index : null;
    }

    public function contains(int $x, int $y): bool
    {
        return $this->panel->overlaps($x, $y, $x + 1, $y + 1);
    }

    public function isInInput(int $x, int $y): bool
    {
        return $this->contains($x, $y) && $y < $this->panel->top + $this->inputHeight;
    }
}
