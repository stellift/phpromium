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
        $matching = $desktop === 'dark' ? self::Dark : self::Light;

        return match ($this) {
            self::Automatic => $matching === self::Dark ? self::Light : self::Dark,
            $matching => self::Automatic,
            default => $matching,
        };
    }
}
