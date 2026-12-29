<?php

declare(strict_types=1);

namespace Phpromium\Shell\Sidebar;

use Phpromium\Shell\Tabs\TabList;

final class SidebarState
{
    public float $scroll = 0;
    public string $status = '';
    public ?float $loadingTime = null;

    public function __construct(public readonly TabList $tabs) {}

    public function isEnabled(Control $control): bool
    {
        return match ($control) {
            Control::Back => $this->tabs->active->history->canMove(-1),
            Control::Forward => $this->tabs->active->history->canMove(1),
            default => true,
        };
    }
}
