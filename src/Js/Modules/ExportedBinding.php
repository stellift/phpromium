<?php

declare(strict_types=1);

namespace Phpromium\Js\Modules;

final class ExportedBinding
{
    /** @param ?string $local null for the namespace of the module */
    public function __construct(public readonly Module $module, public readonly ?string $local) {}

    public function equals(self $other): bool
    {
        return $this->module === $other->module && $this->local === $other->local;
    }
}
