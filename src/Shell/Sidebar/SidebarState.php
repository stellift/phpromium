<?php

declare(strict_types=1);

namespace Phpromium\Shell\Sidebar;

use Phpromium\Shell\Session\ThemeChoice;
use Phpromium\Shell\Tabs\TabList;

final class SidebarState
{
    public float $scroll = 0;
    public string $status = '';
    public ?float $loadingTime = null;
    public ThemeChoice $theme = ThemeChoice::Light;

    public function __construct(public readonly TabList $tabs) {}
}
