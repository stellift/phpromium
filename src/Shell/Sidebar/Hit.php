<?php

declare(strict_types=1);

namespace Phpromium\Shell\Sidebar;

final class Hit
{
    public function __construct(public readonly Control $control, public readonly ?int $tab = null) {}

    public function key(): string
    {
        return "hover:{$this->control->value}:$this->tab";
    }
}
