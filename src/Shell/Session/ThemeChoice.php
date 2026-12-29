<?php

declare(strict_types=1);

namespace Phpromium\Shell\Session;

enum ThemeChoice: string
{
    case Light = 'light';
    case Dark = 'dark';
    case Automatic = 'auto';

    public function next(string $desktop): self
    {
        $opposite = $desktop === 'dark' ? self::Light : self::Dark;

        return $this === $opposite ? self::Automatic : $opposite;
    }
}
