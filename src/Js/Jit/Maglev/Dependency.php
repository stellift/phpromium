<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Maglev;

interface Dependency
{
    public function holds(): bool;
}
