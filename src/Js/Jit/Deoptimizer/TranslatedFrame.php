<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Deoptimizer;

use Phpromium\Js\Runtime\Scope;
use Phpromium\Js\Runtime\ScriptFunction;

final class TranslatedFrame
{
    /** @param array<int,mixed> $registers */
    public function __construct(
        public readonly ScriptFunction $function,
        public readonly int $pc,
        public array $registers,
        public readonly ?int $resultRegister,
        public readonly mixed $self = null,
        public readonly ?Scope $scope = null,
    ) {}
}
