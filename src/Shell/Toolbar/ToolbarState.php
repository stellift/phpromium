<?php

declare(strict_types=1);

namespace Phpromium\Shell\Toolbar;

use Phpromium\Shell\Icons\Icon;
use Phpromium\Shell\Loading;
use Phpromium\Shell\Palette\Palette;
use Phpromium\Shell\Tabs\TabList;

final class ToolbarState
{
    public bool $isActive = true;
    public bool $isMaximized = false;
    public bool $isFullScreen = false;
    public ?ToolbarControl $pressed = null;

    /**
     * @param Palette $address the address field with its suggestions
     * @param ?ButtonLayout $buttons nothing when the desktop draws the window buttons
     */
    public function __construct(public readonly TabList $tabs, private readonly Loading $loading, public readonly Palette $address, public readonly ?ButtonLayout $buttons) {}

    public function isEnabled(ToolbarControl $control): bool
    {
        return match ($control) {
            ToolbarControl::Back => $this->tabs->active->history->canMove(-1),
            ToolbarControl::Forward => $this->tabs->active->history->canMove(1),
            default => true,
        };
    }

    public function isStopping(): bool
    {
        return $this->loading->isPending();
    }

    public function icon(ToolbarControl $control): Icon
    {
        return match ($control) {
            ToolbarControl::Toggle => Icon::Sidebar,
            ToolbarControl::Back => Icon::Back,
            ToolbarControl::Forward => Icon::Forward,
            ToolbarControl::Reload => $this->isStopping() ? Icon::Close : Icon::Reload,
            ToolbarControl::Address => Icon::Search,
            ToolbarControl::Minimize => Icon::Minimize,
            ToolbarControl::Maximize => $this->isMaximized ? Icon::Restore : Icon::Maximize,
            ToolbarControl::Close => Icon::CloseWindow,
        };
    }

    /** @return array<string,string|bool> what the page decides about the look of each control */
    public function looks(): array
    {
        return [
            ToolbarControl::Back->value => $this->isEnabled(ToolbarControl::Back),
            ToolbarControl::Forward->value => $this->isEnabled(ToolbarControl::Forward),
            ToolbarControl::Reload->value => $this->isStopping(),
            ToolbarControl::Address->value => $this->tabs->active->url,
        ];
    }
}
