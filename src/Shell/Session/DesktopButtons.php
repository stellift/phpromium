<?php

declare(strict_types=1);

namespace Phpromium\Shell\Session;

use Phpromium\Shell\Toolbar\ButtonLayout;

final class DesktopButtons
{
    private const SETTING = '/org/gnome/desktop/wm/preferences/button-layout';

    public static function locate(): ButtonLayout
    {
        $directory = SettingsDatabase::directory();

        return $directory === null ? new ButtonLayout() : self::read("$directory/dconf/user");
    }

    public static function read(string $file): ButtonLayout
    {
        $layout = SettingsDatabase::parse((string) @file_get_contents($file))?->text(self::SETTING);

        return $layout === null ? new ButtonLayout() : ButtonLayout::parse($layout);
    }
}
