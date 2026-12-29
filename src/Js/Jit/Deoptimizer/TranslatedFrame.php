<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Deoptimizer;

use Phpromium\Js\Frame;
use Phpromium\Js\Runtime\Scope;
use Phpromium\Js\Runtime\ScriptFunction;

final class TranslatedFrame
{
    /**
     * @param array<int,mixed> $registers
     * @param list<mixed> $arguments
     */
    public function __construct(
        public readonly ScriptFunction $function,
        public readonly int $pc,
        public array $registers,
        public readonly ?int $resultRegister,
        public readonly mixed $self = null,
        public readonly ?Scope $scope = null,
        public readonly int $handler = Frame::NO_HANDLER,
        public readonly array $arguments = [],
        public readonly bool $isConstructing = false,
        public readonly bool $isSuperCall = false,
    ) {}
}
