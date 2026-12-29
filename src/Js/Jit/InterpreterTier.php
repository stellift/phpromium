<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit;

use Closure;
use Phpromium\Js\Bytecode\CodeObject;
use Phpromium\Js\Engine;
use Phpromium\Js\Frame;
use Phpromium\Js\Runtime\ScriptFunction;

final class InterpreterTier implements Tier
{
    public function name(): string
    {
        return 'interpreter';
    }

    public function compile(CodeObject $code): Closure
    {
        return self::interpret(...);
    }

    public static function interpret(Engine $engine, ScriptFunction $callee, mixed $self, array $arguments, mixed $newTarget, ?Frame $frame): mixed
    {
        $code = $callee->code;
        $code->ensureBytecode();
        $registers = $frame->registers ?? array_slice($arguments, 0, $code->literal->parameterCount) + $code->initialRegisters;

        return $engine->resume(new Frame(
            $callee,
            $self,
            $arguments,
            $newTarget,
            $registers,
            $frame->scope ?? $callee->scope,
            $frame->pc ?? 0,
            $frame->handler ?? Frame::NO_HANDLER,
            canOptimize: false,
        ));
    }
}
