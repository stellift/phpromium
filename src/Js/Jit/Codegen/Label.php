<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Codegen;

final class Label
{
    public ?int $position = null;
    /** @var list<int> */
    public array $fixups = [];
}
