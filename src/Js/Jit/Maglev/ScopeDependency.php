<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Maglev;

use Phpromium\Js\Runtime\Scope;

final readonly class ScopeDependency implements Dependency
{
    public function __construct(private Scope $scope, private int $slot, private mixed $value) {}

    public function holds(): bool
    {
        return $this->scope->slots[$this->slot] === $this->value;
    }
}
