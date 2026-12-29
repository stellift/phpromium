<?php

declare(strict_types=1);

namespace Phpromium\Shell\Toolbar;

enum ToolbarControl: string
{
    case Toggle = 'toggle';
    case Back = 'back';
    case Forward = 'forward';
    case Reload = 'reload';
    case Address = 'address';
    case Minimize = 'minimize';
    case Maximize = 'maximize';
    case Close = 'close';

    public const NAVIGATION = [self::Toggle, self::Back, self::Forward, self::Reload];
    public const WINDOW = [self::Minimize, self::Maximize, self::Close];

    public function isOfWindow(): bool
    {
        return in_array($this, self::WINDOW, true);
    }

    public function motion(): string
    {
        return "toolbar:$this->value";
    }
}
