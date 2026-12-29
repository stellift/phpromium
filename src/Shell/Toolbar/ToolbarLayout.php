<?php

declare(strict_types=1);

namespace Phpromium\Shell\Toolbar;

use Phpromium\Graphics\PixelBounds;
use Phpromium\Shell\Sidebar\SidebarLayout;

final class ToolbarLayout
{
    public const HEIGHT = 42;
    private const PADDING = 8;
    private const NAVIGATION_LEFT = SidebarLayout::BUTTON_LEFT;
    private const BUTTON = 30;
    private const TOP = 6;
    private const STEP = 32;
    private const WINDOW_STEP = 34;
    private const GAP = 8;

    public readonly PixelBounds $area;
    public readonly PixelBounds $field;
    private readonly int $navigationLeft;
    private readonly int $windowLeft;

    /** @param ?ButtonLayout $layout nothing when the desktop draws the window buttons */
    public function __construct(int $width, int $cardLeft, private readonly ?ButtonLayout $layout)
    {
        $this->area = new PixelBounds(0, 0, $width, self::HEIGHT);
        $isLeft = $layout !== null && $layout->isLeft;
        $windowWidth = count($layout->buttons ?? []) * self::WINDOW_STEP;
        $this->windowLeft = $isLeft ? self::PADDING : $width - self::PADDING - $windowWidth;
        $this->navigationLeft = $isLeft && $windowWidth > 0 ? self::PADDING + $windowWidth + self::GAP : self::NAVIGATION_LEFT;
        $start = $this->bounds(ToolbarControl::Reload)->right + self::GAP;
        $end = $isLeft || $windowWidth === 0 ? $width - self::PADDING : $this->windowLeft - self::GAP;
        $this->field = new PixelBounds(max($start, $cardLeft), self::TOP, max($start, $end), self::TOP + self::BUTTON);
    }

    public function bounds(ToolbarControl $control): ?PixelBounds
    {
        if ($control === ToolbarControl::Address) {
            return $this->field;
        }
        $buttons = $control->isOfWindow() ? $this->layout->buttons ?? [] : ToolbarControl::NAVIGATION;
        $index = array_search($control, $buttons, true);
        if ($index === false) {
            return null;
        }
        $left = $control->isOfWindow() ? $this->windowLeft + $index * self::WINDOW_STEP : $this->navigationLeft + $index * self::STEP;

        return new PixelBounds($left, self::TOP, $left + ($control->isOfWindow() ? self::WINDOW_STEP : self::BUTTON), self::TOP + self::BUTTON);
    }

    /** @return list<ToolbarControl> */
    public function controls(): array
    {
        return [...ToolbarControl::NAVIGATION, ToolbarControl::Address, ...($this->layout->buttons ?? [])];
    }

    public function contains(int $x, int $y): bool
    {
        return $this->area->overlaps($x, $y, $x + 1, $y + 1);
    }

    public function hit(int $x, int $y): ?ToolbarControl
    {
        return array_find($this->controls(), fn(ToolbarControl $control) => $this->target($control)->overlaps($x, $y, $x + 1, $y + 1));
    }

    private function target(ToolbarControl $control): PixelBounds
    {
        $bounds = $this->bounds($control);
        $isLast = !$this->layout?->isLeft && $control === array_last($this->layout->buttons ?? []);

        return $control->isOfWindow() ? new PixelBounds($bounds->left, 0, $isLast ? $this->area->right : $bounds->right, $bounds->bottom) : $bounds;
    }
}
