<?php

declare(strict_types=1);

namespace Phpromium\Shell;

use Phpromium\Graphics\PixelBounds;

final class ShellLayout
{
    public const GUTTER = 8;
    public const CARD_RADIUS = 12;
    public const RAIL_WIDTH = 56;
    public const MIN_SIDEBAR = 184;
    public const DEFAULT_SIDEBAR = 240;
    public const MAX_SIDEBAR = 360;
    public const BARE_STRIP = 42;
    private const MIN_WINDOW_FOR_SIDEBAR = 640;
    private const MIN_PAGE = 80;

    public readonly PixelBounds $window;
    public readonly PixelBounds $page;

    public function __construct(public readonly int $width, public readonly int $height, public readonly int $sidebarWidth, public readonly bool $isBare)
    {
        $this->window = new PixelBounds(0, 0, $width, $height);
        $this->page = $isBare
            ? new PixelBounds(0, self::BARE_STRIP, $width, $height)
            : new PixelBounds($sidebarWidth, self::GUTTER, max($sidebarWidth + self::MIN_PAGE, $width - self::GUTTER), $height - self::GUTTER);
    }

    public static function allowsSidebar(int $windowWidth): bool
    {
        return $windowWidth >= self::MIN_WINDOW_FOR_SIDEBAR;
    }

    public static function clampSidebar(int $width, int $windowWidth): int
    {
        return max(self::MIN_SIDEBAR, min(self::MAX_SIDEBAR, intdiv($windowWidth, 2), $width));
    }

    public function pageWidth(): int
    {
        return $this->page->right - $this->page->left;
    }

    public function pageHeight(): int
    {
        return $this->page->bottom - $this->page->top;
    }

    public function isInPage(int $x, int $y): bool
    {
        return $this->page->overlaps($x, $y, $x + 1, $y + 1);
    }

    public function loadingArea(): PixelBounds
    {
        return new PixelBounds($this->page->left + self::CARD_RADIUS, 1, $this->page->right - self::CARD_RADIUS, 1 + LoadingBar::HEIGHT);
    }
}
