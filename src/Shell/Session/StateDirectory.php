<?php

declare(strict_types=1);

namespace Phpromium\Shell\Session;

final class StateDirectory
{
    public static function locate(): ?string
    {
        $state = (string) getenv('XDG_STATE_HOME');
        $home = (string) getenv('HOME');

        return match (true) {
            str_starts_with($state, '/') => "$state/phpromium",
            str_starts_with($home, '/') => "$home/.local/state/phpromium",
            default => null,
        };
    }
}
