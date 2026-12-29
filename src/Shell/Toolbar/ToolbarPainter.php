<?php

declare(strict_types=1);

namespace Phpromium\Shell\Toolbar;

use Phpromium\Graphics\Canvas;
use Phpromium\Graphics\PixelBounds;
use Phpromium\Shell\Icons\IconPainter;
use Phpromium\Shell\Motion\Motion;
use Phpromium\Shell\Sidebar\TabRow;
use Phpromium\Shell\Theme;

final class ToolbarPainter
{
    public const PRESSED_CRIMSON = [186, 24, 58, 1.0];
    public const WHITE = [255, 255, 255, 1.0];
    public const RESTING_OPACITY = 0.7;
    private const DISABLED_OPACITY = 0.35;
    private const PRESSED_STRENGTH = 2.2;
    private const RADIUS = 8.0;
    private const ICON_SIZE = 16;

    public function __construct(
        private readonly Canvas $canvas,
        private readonly ToolbarLayout $layout,
        private readonly Theme $theme,
        private readonly Motion $motion,
        private readonly AddressPainter $address,
    ) {}

    public function paint(ToolbarState $state): void
    {
        foreach ($this->layout->controls() as $control) {
            $area = $this->layout->bounds($control);
            if (!$this->canvas->clip->overlaps($area->left, $area->top, $area->right, $area->bottom)) {
                continue;
            }
            if ($control === ToolbarControl::Address) {
                $this->address->paint($this->canvas, $area, $state->address, $state->tabs->active->url, $this->theme, $this->motion->value($control->motion()));
            } else {
                $this->paintButton($control, $area, $state);
            }
        }
    }

    private function paintButton(ToolbarControl $control, PixelBounds $area, ToolbarState $state): void
    {
        $isEnabled = $state->isEnabled($control);
        $hover = $isEnabled ? $this->motion->value($control->motion()) : 0.0;
        $isPressed = $state->pressed === $control && $hover > 0;
        TabRow::round($this->canvas, $area, $this->ground($control, $isPressed, $hover), self::RADIUS);
        $left = $area->left + intdiv($area->right - $area->left - self::ICON_SIZE, 2);
        $top = $area->top + intdiv($area->bottom - $area->top - self::ICON_SIZE, 2);
        IconPainter::draw($this->canvas, $state->icon($control), $left, $top, match (true) {
            $control === ToolbarControl::Close && $hover > 0.5 => self::WHITE,
            !$isEnabled => Theme::faded($this->theme->ink, self::DISABLED_OPACITY),
            $control->isOfWindow() && !$state->isActive && $hover <= 0 => Theme::faded($this->theme->ink, self::RESTING_OPACITY),
            default => $this->theme->ink,
        });
    }

    /** @return array{int,int,int,float} */
    private function ground(ToolbarControl $control, bool $isPressed, float $hover): array
    {
        return match (true) {
            $control === ToolbarControl::Close => Theme::faded($isPressed ? self::PRESSED_CRIMSON : Theme::CRIMSON, $hover),
            $isPressed => Theme::faded($this->theme->hover, self::PRESSED_STRENGTH),
            default => Theme::faded($this->theme->hover, $hover),
        };
    }
}
