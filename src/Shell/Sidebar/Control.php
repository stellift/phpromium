<?php

declare(strict_types=1);

namespace Phpromium\Shell\Sidebar;

use Phpromium\Shell\Icons\Icon;
use Phpromium\Shell\Session\ThemeChoice;

enum Control: string
{
    case Toggle = 'toggle';
    case Back = 'back';
    case Forward = 'forward';
    case Reload = 'reload';
    case Address = 'address';
    case NewTab = 'new-tab';
    case Appearance = 'appearance';
    case Tab = 'tab';
    case CloseTab = 'close-tab';
    case Edge = 'edge';

    /** @return list<self> */
    public static function buttons(): array
    {
        return [self::Toggle, self::Back, self::Forward, self::Reload, self::Appearance];
    }

    public function icon(ThemeChoice $choice): Icon
    {
        return match ($this) {
            self::Toggle => Icon::Sidebar,
            self::Back => Icon::Back,
            self::Forward => Icon::Forward,
            self::Reload => Icon::Reload,
            self::Appearance => match ($choice) {
                ThemeChoice::Light => Icon::Sun,
                ThemeChoice::Dark => Icon::Moon,
                ThemeChoice::Automatic => Icon::Contrast,
            },
            self::Address => Icon::Search,
            self::CloseTab => Icon::Close,
            default => Icon::Plus,
        };
    }
}
