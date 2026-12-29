<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Deoptimizer;

use Phpromium\Js\Frame;
use Phpromium\Js\Jit\Maglev\Ir\ValueNode;
use Phpromium\Js\Runtime\ScriptFunction;

final class DeoptFrame
{
    /** @param array<int,ValueNode> $registers */
    public function __construct(
        public readonly ScriptFunction $function,
        public readonly int $pc,
        public readonly array $registers,
        public readonly ?self $parent = null,
        public readonly ?int $resultRegister = null,
        public readonly bool $isLoopEntry = false,
        public readonly ?int $scopeRegister = null,
        public readonly int $handler = Frame::NO_HANDLER,
        public readonly bool $isConstructing = false,
        public readonly bool $isSuperCall = false,
    ) {}

    /** @return non-empty-list<self> */
    public function withParents(): array
    {
        return [$this, ...($this->parent?->withParents() ?? [])];
    }
}
