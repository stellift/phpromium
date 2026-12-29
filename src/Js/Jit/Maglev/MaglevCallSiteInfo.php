<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Maglev;

use Phpromium\Js\Jit\Maglev\Ir\CallKnownJSFunction;
use Phpromium\Js\Jit\Maglev\Ir\ValueNode;
use Phpromium\Js\Runtime\ScriptFunction;

final class MaglevCallSiteInfo
{
    /** @param list<ValueNode> $arguments */
    public function __construct(
        public readonly CallKnownJSFunction $call,
        public readonly array $arguments,
        public readonly KnownNodeAspects $aspects,
        public readonly int $inliningDepth,
    ) {}

    public function target(): ScriptFunction
    {
        return $this->call->lazyDeoptInfo->target;
    }

    public function bytecodeSize(): int
    {
        $code = $this->target()->code;
        $code->ensureBytecode();

        return count($code->instructions);
    }
}
