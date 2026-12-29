<?php

declare(strict_types=1);

namespace Phpromium\Js;

use Phpromium\Js\Runtime\Scope;
use Phpromium\Js\Runtime\ScriptFunction;

final class Frame
{
    public const NO_HANDLER = -1;

    /**
     * @param list<mixed> $arguments
     * @param list<mixed> $registers
     */
    public function __construct(
        public readonly ScriptFunction $callee,
        public readonly mixed $self,
        public readonly array $arguments,
        public readonly mixed $newTarget,
        public array $registers,
        public ?Scope $scope,
        public int $pc = 0,
        public int $handler = self::NO_HANDLER,
        public readonly bool $canOptimize = true,
    ) {}
}
