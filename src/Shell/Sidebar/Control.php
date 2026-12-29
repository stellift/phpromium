<?php

declare(strict_types=1);

namespace Phpromium\Shell\Sidebar;

use Phpromium\Shell\Icons\Icon;
use Phpromium\Shell\Session\ThemeChoice;

enum Control: string
{
    case NewTab = 'new-tab';
    case Appearance = 'appearance';
    case Tab = 'tab';
    case CloseTab = 'close-tab';
    case Edge = 'edge';

    public function icon(ThemeChoice $choice): Icon
    {
        return match ($this) {
            self::Appearance => match ($choice) {
                ThemeChoice::Light => Icon::Sun,
                ThemeChoice::Dark => Icon::Moon,
                ThemeChoice::Automatic => Icon::Contrast,
            },
            self::CloseTab => Icon::Close,
            default => Icon::Plus,
        };
    }
}
