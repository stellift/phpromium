<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Maglev\Ir;

use Phpromium\Js\Jit\Codegen\Builtin;
use Phpromium\Js\Jit\Codegen\Condition;
use Phpromium\Js\Jit\Codegen\IsolateData;
use Phpromium\Js\Jit\Codegen\Label;
use Phpromium\Js\Jit\Codegen\Register;
use Phpromium\Js\Jit\Deoptimizer\LazyDeoptInfo;
use Phpromium\Js\Jit\Maglev\MaglevAssembler;
use Phpromium\Js\Jit\Maglev\NodeType;

final class LoadNamedGeneric extends CallBuiltin
{
    public function __construct(Builtin $builtin, LazyDeoptInfo $lazyDeoptInfo, ValueNode $object, ValueNode $key)
    {
        parent::__construct($builtin, 'getNamed', NodeType::UNKNOWN, $lazyDeoptInfo, $object, $key);
    }

    protected function prepareSlowPath(MaglevAssembler $masm, Label $done): void
    {
        $hasNoGetter = new Label();
        $masm->testq(Register::R11, Register::R11);
        $masm->j(Condition::Equal, $hasNoGetter);
        $masm->push($this->inputs[0]->location);
        $masm->pushq(Register::R11);
        $masm->xorl(Register::RAX, Register::RAX);
        $masm->callBuiltin(Builtin::CallFunction);
        $masm->recordLazyDeopt($this->lazyDeoptInfo);
        $masm->addq(Register::RSP, 2 * IsolateData::WORD);
        $masm->jmp($done);
        $masm->bind($hasNoGetter);
    }
}
