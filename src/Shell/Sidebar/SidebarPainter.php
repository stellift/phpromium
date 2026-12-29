<?php

declare(strict_types=1);

namespace Phpromium\Shell\Sidebar;

use Phpromium\Graphics\Canvas;
use Phpromium\Graphics\PixelBounds;
use Phpromium\Shell\Icons\Icon;
use Phpromium\Shell\Icons\IconPainter;
use Phpromium\Shell\LoadingDots;
use Phpromium\Shell\Motion\Motion;
use Phpromium\Shell\Session\ThemeChoice;
use Phpromium\Shell\Tabs\Address;
use Phpromium\Shell\Tabs\Tab;
use Phpromium\Shell\Tabs\TabList;
use Phpromium\Shell\Text;
use Phpromium\Shell\Theme;
use Phpromium\Shell\Typeface;

final class SidebarPainter
{
    private const BUTTON_RADIUS = 8.0;
    private const ICON_SIZE = 16;
    private const TEXT_LEFT = 36;
    private const TEXT_RIGHT = 10;
    private const SHORTCUT = 'Ctrl T';
    private const QUIET_MARGIN = 8;
    private const DISABLED_OPACITY = 0.35;

    /** @param list<string> $ground */
    public function __construct(
        private readonly Canvas $canvas,
        private readonly array $ground,
        private readonly SidebarLayout $layout,
        private readonly Theme $theme,
        private readonly Motion $motion,
    ) {}

    public function paint(SidebarState $state): void
    {
        $clip = $this->canvas->clip;
        foreach (Control::buttons() as $control) {
            $this->paintButton($control, $state->isEnabled($control), $state->theme);
        }
        $this->paintAddress($state->tabs->active->url);
        $this->paintNewTab();
        $this->paintStatus($state->status);
        $this->canvas->clip = $clip->intersect($this->layout->list());
        if (!$this->canvas->clip->isEmpty()) {
            $this->paintTabs($state->tabs, $state->scroll, $state->loadingTime);
        }
        $this->canvas->clip = $clip;
    }

    private function isDamaged(PixelBounds $area): bool
    {
        return $this->canvas->clip->overlaps($area->left, $area->top, $area->right, $area->bottom);
    }

    private function hover(Hit $hit): float
    {
        return $this->motion->value($hit->key());
    }

    private function paintButton(Control $control, bool $isEnabled, ThemeChoice $choice): void
    {
        $area = $this->layout->bounds($control);
        if (!$this->isDamaged($area)) {
            return;
        }
        $hover = $isEnabled ? $this->hover(new Hit($control)) : 0;
        TabRow::round($this->canvas, $area, $this->theme->ground, self::BUTTON_RADIUS);
        TabRow::round($this->canvas, $area, Theme::faded($this->theme->hover, $hover), self::BUTTON_RADIUS);
        $inset = intdiv($area->right - $area->left - self::ICON_SIZE, 2);
        IconPainter::draw($this->canvas, $control->icon($choice), $area->left + $inset, $area->top + $inset, Theme::faded($this->theme->ink, $isEnabled ? 1 : self::DISABLED_OPACITY));
    }

    private function paintAddress(string $url): void
    {
        $url = Address::wanted($url);
        $area = $this->layout->bounds(Control::Address);
        if (!$this->isDamaged($area)) {
            return;
        }
        $theme = $this->theme;
        TabRow::round($this->canvas, $area, $theme->field);
        TabRow::round($this->canvas, $area, Theme::faded($theme->hover, $this->hover(new Hit(Control::Address))));
        $icon = match (true) {
            str_starts_with($url, 'https:') => Icon::Lock,
            str_starts_with($url, 'http:') => Icon::Globe,
            str_starts_with($url, 'file:') => Icon::File,
            default => Icon::Search,
        };
        IconPainter::draw($this->canvas, $icon, TabRow::iconLeft($area, $this->layout->isRail), $area->top + 10, $theme->muted);
        if (!$this->layout->isRail) {
            $address = Address::editable($url) === '' ? 'Search or enter address' : Address::describe($url);
            Text::draw($this->canvas, $area->left + self::TEXT_LEFT, $area, $address, Address::editable($url) === '' ? $theme->muted : $theme->ink, $area->right - $area->left - self::TEXT_LEFT - 10);
        }
    }

    private function paintNewTab(): void
    {
        $area = $this->layout->bounds(Control::NewTab);
        if (!$this->isDamaged($area)) {
            return;
        }
        $theme = $this->theme;
        TabRow::round($this->canvas, $area, Theme::faded($theme->hover, $this->hover(new Hit(Control::NewTab))));
        IconPainter::draw($this->canvas, Icon::Plus, TabRow::iconLeft($area, $this->layout->isRail), $area->top + 10, $theme->muted);
        if (!$this->layout->isRail) {
            Text::draw($this->canvas, $area->left + self::TEXT_LEFT, $area, 'New tab', $theme->muted, 80);
            $width = Typeface::accent()->width(self::SHORTCUT, Text::SMALL);
            Text::draw($this->canvas, (int) ($area->right - self::TEXT_RIGHT - $width), $area, self::SHORTCUT, $theme->muted, $width + 1, Text::SMALL, Typeface::accent());
        }
        $this->paintSeparator($area->bottom + 3);
    }

    private function paintSeparator(int $top): void
    {
        $area = $this->layout->bounds(Control::NewTab);
        for ($x = $area->left + 10; $x < $area->right - 10; $x += 4) {
            $this->canvas->fillRect($x, $top, 2, 2, $this->theme->line);
        }
    }

    private function paintStatus(string $status): void
    {
        $area = $this->layout->status();
        if ($this->layout->isRail || $status === '' || !$this->isDamaged($area)) {
            return;
        }
        $width = Typeface::accent()->width($status, Text::SMALL);
        $chip = new PixelBounds((int) ($area->right - $width - 16), $area->top + 4, $area->right, $area->bottom - 4);
        TabRow::round($this->canvas, $chip, $this->theme->ground);
        Text::draw($this->canvas, $chip->left + 8, $area, $status, $this->theme->muted, $width + 1, Text::SMALL, Typeface::accent());
    }

    private function paintTabs(TabList $list, float $scroll, ?float $loadingTime): void
    {
        $activeArea = $this->layout->tab($this->motion->value('selection') - $scroll);
        $inactive = array_filter($list->tabs, static fn(Tab $tab) => $tab !== $list->active);
        foreach ([...$inactive, $list->active] as $tab) {
            if ($tab === $list->active) {
                TabRow::paintSelection($this->canvas, $activeArea, $this->ground, $this->theme, $this->quietWidth($tab, $activeArea));
            }
            $area = $this->layout->tab($this->motion->value("tab:$tab->id") - $scroll);
            if ($this->isDamaged($area)) {
                $this->paintTab($tab, $area, $tab === $list->active, $tab === $list->active ? $loadingTime : null);
            }
        }
    }

    private function quietWidth(Tab $tab, PixelBounds $area): float
    {
        $width = $area->right - $area->left;

        return $this->layout->isRail ? $width : min($width, self::TEXT_LEFT + Typeface::text(Typeface::MEDIUM)->width($tab->label(), Text::SIZE) + self::QUIET_MARGIN);
    }

    private function paintTab(Tab $tab, PixelBounds $area, bool $isActive, ?float $loadingTime): void
    {
        $theme = $this->theme;
        $presence = $this->motion->value("open:$tab->id", 1);
        $closeHover = $this->hover(new Hit(Control::CloseTab, $tab->id));
        $hover = max($closeHover, $this->hover(new Hit(Control::Tab, $tab->id)));
        if (!$isActive) {
            TabRow::round($this->canvas, $area, Theme::faded($theme->hover, $hover));
        }
        $iconLeft = TabRow::iconLeft($area, $this->layout->isRail) - (int) round((1 - $presence) * 10);
        if ($loadingTime === null) {
            TabRow::paintIcon($this->canvas, $tab, $iconLeft, $area->top + 10, $theme);
        } else {
            LoadingDots::paint($this->canvas, $iconLeft, $area->top + 10, $loadingTime, $this->theme->isDark ? Theme::IRIS : Theme::BLUE);
        }
        if ($this->layout->isRail) {
            return;
        }
        $close = $this->layout->closeButton($area);
        $right = $hover > 0 ? $close->left - 4 : $area->right - 12;
        $left = $area->left + self::TEXT_LEFT - (int) round((1 - $presence) * 10);
        Text::draw($this->canvas, $left, $area, $tab->label(), Theme::faded($isActive ? $theme->ink : $theme->muted, $presence), $right - $left, font: Typeface::text($isActive ? Typeface::MEDIUM : Typeface::REGULAR));
        if ($hover > 0) {
            TabRow::round($this->canvas, $close, Theme::faded($isActive ? $theme->paper : $theme->hover, $isActive ? 1 : $closeHover), 7.0);
            $isActive && TabRow::round($this->canvas, $close, Theme::faded($theme->hover, $closeHover), 7.0);
            IconPainter::draw($this->canvas, Icon::Close, $close->left + 3, $close->top + 3, Theme::faded($theme->ink, $hover));
        }
    }
}
