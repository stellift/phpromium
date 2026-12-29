<?php

declare(strict_types=1);

namespace Phpromium\Js\Runtime;

final class Scope
{
    /** @var list<mixed> */
    public array $slots;

    public function __construct(public readonly ?Scope $parent, int $size)
    {
        $this->slots = array_fill(0, $size, null);
    }

    public function copy(): self
    {
        $copy = new self($this->parent, 0);
        $copy->slots = $this->slots;

        return $copy;
    }
}
